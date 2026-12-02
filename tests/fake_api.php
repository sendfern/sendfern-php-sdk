<?php
// Router for `php -S`: a fake Sendfern API. Each request is logged to
// requests.jsonl and answered with the next response queued in queue.json
// (200 {} when the queue is empty). Both files live in SENDFERN_FAKE_DIR.

$dir = getenv('SENDFERN_FAKE_DIR');
$headers = [];
foreach ($_SERVER as $key => $value) {
    if (str_starts_with($key, 'HTTP_')) {
        $headers[str_replace('_', '-', substr($key, 5))] = $value;
    }
}
if (isset($_SERVER['CONTENT_TYPE'])) {
    $headers['CONTENT-TYPE'] = $_SERVER['CONTENT_TYPE'];
}
file_put_contents("$dir/requests.jsonl", json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'path' => $_SERVER['REQUEST_URI'],
    'headers' => $headers,
    'body' => file_get_contents('php://input'),
]) . "\n", FILE_APPEND | LOCK_EX);

$queue = json_decode((string) @file_get_contents("$dir/queue.json"), true) ?: [];
$response = array_shift($queue) ?? ['status' => 200, 'body' => new stdClass()];
file_put_contents("$dir/queue.json", json_encode($queue));

http_response_code($response['status']);
foreach ($response['headers'] ?? [] as $name => $value) {
    header("$name: $value");
}
if ($response['status'] !== 204) {
    header('Content-Type: application/json');
    echo is_string($response['body'] ?? null) ? $response['body'] : json_encode($response['body'] ?? new stdClass());
}
