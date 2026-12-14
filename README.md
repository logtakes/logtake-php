# Logtakes for PHP

Requires PHP 8.1+ and ext-curl. From your application's Composer directory register the local SDK checkout, then install:

    composer config repositories.logtakes-php path /absolute/path/to/backend-api/packages/php
    composer require 'logtakes/logtakes-php:@dev'

In project setup select PHP and create a server DSN. Set LOGTAKES_DSN privately in the PHP process environment. Use HTTPS in production.

    require __DIR__.'/vendor/autoload.php';
    $reporter = new \Logtakes\Php\Reporter(getenv('LOGTAKES_DSN') ?: '', __DIR__, ['Inventory unavailable']);
    $issue = $reporter->capture(new RuntimeException('Inventory unavailable'));

Open the returned URL or Issues → Backend. In your existing exception handler call capture($exception) once before continuing normal error handling. Delivery runs synchronously with a two-second timeout and returns null on failure. Only exact allowlisted messages are sent. Files outside the project root are masked. No request data or stack arguments are sent.
