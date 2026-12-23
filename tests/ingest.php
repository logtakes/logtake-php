<?php

// Stand-in ingest endpoint for ReporterTest. The bearer token "slow" delays the response by 700 ms.
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') === 'Bearer slow') {
    usleep(700000);
}
file_put_contents(getenv('LOGTAKES_TEST_PAYLOAD'), file_get_contents('php://input'));
header('Content-Type: application/json');
http_response_code(201);
echo json_encode(['issue_url' => 'http://app.example.test/i/1']);
