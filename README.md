# Logtakes for PHP

Requires PHP 8.1+ and ext-curl. Install from Packagist in your application's Composer directory:

    composer require logtakes/logtakes-php

In project setup select PHP and create a server DSN. Set LOGTAKES_DSN privately in the PHP process environment. Use HTTPS in production.

    require __DIR__.'/vendor/autoload.php';
    $reporter = new \Logtakes\Php\Reporter(getenv('LOGTAKES_DSN') ?: '', __DIR__, ['Inventory unavailable']);
    $issue = $reporter->capture(new RuntimeException('Inventory unavailable'));

Open the returned URL or Issues → Backend. In your existing exception handler call capture($exception) once before continuing normal error handling. Delivery runs synchronously and returns null on failure. Only exact allowlisted messages are sent. Files outside the project root are masked. No request data or stack arguments are sent.

## Delivery timeout (v0.1.1+)

The plain PHP reporter has a 2,000 ms total delivery timeout by default (500 ms before v0.1.2, which was too short for distant or slow connections). The optional named constructor argument `timeoutMs` is clamped to 1–2,000 ms. Calling `capture()` directly still waits for delivery. If your application already has a background job system, call the reporter from its worker instead of waiting in the request handler.

## Delivery failures (v0.1.2+)

When `capture()` returns null, the reporter's public `failure` property says why: an invalid DSN, an unreachable or slow endpoint, or the HTTP status the ingest endpoint returned. It is null after a successful delivery.

    if ($reporter->capture($exception) === null) {
        error_log($reporter->failure);
    }

Stack frames now include the class name. Closure and anonymous class names are sent without the source path PHP 8.4 embeds in them.
