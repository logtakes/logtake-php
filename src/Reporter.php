<?php

namespace Logtakes\Php;

use Throwable;

final class Reporter
{
    /** Why the last capture() returned null, or null after a successful delivery. */
    public ?string $failure = null;

    public function __construct(
        private string $dsn,
        private string $projectRoot,
        private array $publicMessages = [],
        private string $environment = 'production',
        private int $timeoutMs = 2000,
    ) {}

    /** Returns the accepted issue URL, or null if delivery fails. */
    public function capture(Throwable $error): ?string
    {
        $this->failure = 'Logtakes report could not be built.';
        try {
            $url = parse_url($this->dsn);
            if (!is_array($url) || !in_array($url['scheme'] ?? '', ['http', 'https'], true)
                || empty($url['host']) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $url['user'] ?? '')
                || !preg_match('~/api/v1/php/[0-9]+/events$~D', $url['path'] ?? '')) {
                $this->failure = 'Logtakes DSN is invalid. Use the PHP server DSN from project setup.';
                return null;
            }
            $endpoint = $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '').$url['path'];
            $id = random_bytes(16);
            $id[6] = chr((ord($id[6]) & 15) | 64);
            $id[8] = chr((ord($id[8]) & 63) | 128);
            $frames = [];
            foreach (array_slice($error->getTrace(), 0, 12) as $frame) {
                if (isset($frame['file'], $frame['line'])) {
                    $frames[] = [$this->frameName($frame), $this->file($frame['file']).':'.$frame['line']];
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
                CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => min(1000, $timeout), CURLOPT_TIMEOUT_MS => $timeout,
                // Without this, some libcurl builds fail at once when a timeout is under one second.
                CURLOPT_NOSIGNAL => true,
            ]);
            $body = curl_exec($request);
            if (!is_string($body)) {
                $this->failure = 'Logtakes endpoint unreachable or timed out.';
                return null;
            }
            $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
            $issue = json_decode($body, true)['issue_url'] ?? null;
            if (!in_array($status, [200, 201], true) || !is_string($issue)) {
                $this->failure = 'Logtakes ingest returned HTTP '.$status.'.';
                return null;
            }
            $this->failure = null;
            return $issue;
        } catch (Throwable) {
            return null;
        }
    }

    private function frameName(array $frame): string
    {
        // PHP can embed a source path in generated closure and anonymous class names.
        $class = $frame['class'] ?? '';
        $function = $frame['function'] ?? 'call';
        if (str_contains($class, '@anonymous')) {
            $class = 'AnonymousClass';
        }
        if (str_contains($function, '{closure')) {
            $function = '{closure}';
        }

        return substr($class.($frame['type'] ?? '').$function, 0, 240);
    }

    private function file(string $file): string
    {
        $root = realpath($this->projectRoot);
        $prefix = rtrim((string) $root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        return $root !== false && str_starts_with($file, $prefix) ? substr($file, strlen($prefix)) : '[external]';
    }
}
