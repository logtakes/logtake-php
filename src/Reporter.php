<?php

namespace Logtakes\Php;

use Throwable;

final class Reporter
{
    public function __construct(
        private string $dsn,
        private string $projectRoot,
        private array $publicMessages = [],
        private string $environment = 'production',
        private int $timeoutMs = 500,
    ) {}

    /** Returns the accepted issue URL, or null if delivery fails. */
    public function capture(Throwable $error): ?string
    {
        try {
            $url = parse_url($this->dsn);
            if (!is_array($url) || !in_array($url['scheme'] ?? '', ['http', 'https'], true)
                || empty($url['host']) || !preg_match('/^[a-zA-Z0-9]+$/D', $url['user'] ?? '')
                || !preg_match('~/api/v1/php/[0-9]+/events$~D', $url['path'] ?? '')) {
                return null;
            }
            $endpoint = $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '').$url['path'];
            $id = random_bytes(16);
            $id[6] = chr((ord($id[6]) & 15) | 64);
            $id[8] = chr((ord($id[8]) & 63) | 128);
            $frames = [];
            foreach (array_slice($error->getTrace(), 0, 12) as $frame) {
                if (isset($frame['file'], $frame['line'])) {
                    $frames[] = [$frame['function'] ?? 'call', $this->file($frame['file']).':'.$frame['line']];
                }
            }
            $data = [
                'event_id' => vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($id), 4)),
                'class' => str_contains($error::class, '@anonymous') ? 'AnonymousException' : $error::class,
                'message' => in_array($error->getMessage(), $this->publicMessages, true) ? $error->getMessage() : '[masked]',
                'file' => $this->file($error->getFile()), 'line' => $error->getLine(),
                'route' => PHP_SAPI === 'cli' ? 'CLI' : 'HTTP', 'environment' => $this->environment,
                'occurred_at' => gmdate(DATE_ATOM), 'frames' => $frames,
            ];
            $timeout = max(1, min(2000, $this->timeoutMs));
            $request = curl_init($endpoint);
            curl_setopt_array($request, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($data, JSON_THROW_ON_ERROR),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer '.$url['user']],
                CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => min(500, $timeout), CURLOPT_TIMEOUT_MS => $timeout,
            ]);
            $body = curl_exec($request);
            if (!is_string($body) || !in_array(curl_getinfo($request, CURLINFO_RESPONSE_CODE), [200, 201], true)) {
                return null;
            }
            return json_decode($body, true)['issue_url'] ?? null;
        } catch (Throwable) {
            return null;
        }
    }

    private function file(string $file): string
    {
        $root = realpath($this->projectRoot);
        $prefix = rtrim((string) $root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        return $root !== false && str_starts_with($file, $prefix) ? substr($file, strlen($prefix)) : '[external]';
    }
}
