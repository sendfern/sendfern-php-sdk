<?php
// The SDK's tests, with no dependencies: `php tests/run.php`.
// A fake API runs on PHP's built-in web server; nothing touches the network.

declare(strict_types=1);

use Sendfern\Resources\Resource;
use Sendfern\Sendfern;
use Sendfern\SendfernException;
use Sendfern\Webhook;

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Sendfern\\')) {
        require __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 9)) . '.php';
    }
});

// -- fake API -------------------------------------------------------------
$dir = sys_get_temp_dir() . '/sendfern-php-tests-' . getmypid();
@mkdir($dir);
$probe = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
fclose($probe);
$server = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/fake_api.php'],
    [0 => ['pipe', 'r'], 1 => ['file', "$dir/server.log", 'a'], 2 => ['file', "$dir/server.log", 'a']],
    $pipes,
    null,
    array_merge(getenv(), ['SENDFERN_FAKE_DIR' => $dir]),
);
register_shutdown_function(static function () use ($server, $dir): void {
    proc_terminate($server);
    array_map('unlink', glob("$dir/*") ?: []);
    @rmdir($dir);
});
for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(50_000);
}
$base = "http://127.0.0.1:$port";

function respond(array ...$responses): void
{
    global $dir;
    file_put_contents("$dir/queue.json", json_encode($responses));
    @unlink("$dir/requests.jsonl");
}

function requests(): array
{
    global $dir;
    $lines = file_exists("$dir/requests.jsonl") ? file("$dir/requests.jsonl", FILE_IGNORE_NEW_LINES) : [];
    return array_map(static fn (string $l): array => json_decode($l, true), $lines);
}

function check(bool $ok, string $what): void
{
    if (!$ok) {
        throw new RuntimeException($what);
    }
}

function same(mixed $expected, mixed $actual, string $what = ''): void
{
    check($expected === $actual, trim("$what: expected " . var_export($expected, true) . ', got ' . var_export($actual, true)));
}

function raises(string $class, callable $fn): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        check($e instanceof $class, 'expected ' . $class . ', got ' . get_class($e) . ': ' . $e->getMessage());
        return $e;
    }
    throw new RuntimeException("expected $class, nothing was thrown");
}

putenv('SENDFERN_API_KEY');
putenv('SENDFERN_BASE_URL');
$sk = new Sendfern('sk_test_abc', $base);

$tests = [
    'needs a key' => function () use ($base) {
        raises(InvalidArgumentException::class, fn () => new Sendfern('', $base));
        putenv('SENDFERN_API_KEY=sk_test_env');
        try {
            new Sendfern(null, $base);
        } finally {
            putenv('SENDFERN_API_KEY');
        }
    },

    'user agent carries the version' => function () use ($sk) {
        check((bool) preg_match('/^\d+\.\d+\.\d+$/', Sendfern::VERSION), 'VERSION is semver');
        respond(['status' => 200, 'body' => ['data' => []]]);
        $sk->domains->list();
        same('sendfern-php/' . Sendfern::VERSION, requests()[0]['headers']['USER-AGENT']);
    },

    'default base url' => function () {
        same('https://api.sendfern.com', (new Sendfern('sk_test_x'))->baseUrl);
        putenv('SENDFERN_BASE_URL=https://mail.internal/');
        try {
            same('https://mail.internal', (new Sendfern('sk_test_x'))->baseUrl);
            same('http://localhost:8000', (new Sendfern('sk_test_x', 'http://localhost:8000'))->baseUrl);
        } finally {
            putenv('SENDFERN_BASE_URL');
        }
    },

    'send' => function () use ($sk) {
        respond(['status' => 201, 'body' => ['id' => 'em_1']]);
        $email = $sk->emails->send([
            'from' => 'Acme <a@acme.com>',
            'to' => 'b@x.io',
            'subject' => 'Hi',
            'text' => 'Ünïcode / slash',
            'scheduled_at' => new DateTimeImmutable('2026-12-01T09:00:00+00:00'),
        ], idempotencyKey: 'order-42');
        same('em_1', $email['id']);
        $req = requests()[0];
        same(['POST', '/v1/emails'], [$req['method'], $req['path']]);
        same('Bearer sk_test_abc', $req['headers']['AUTHORIZATION']);
        same('order-42', $req['headers']['IDEMPOTENCY-KEY']);
        same('application/json', $req['headers']['CONTENT-TYPE']);
        $body = json_decode($req['body'], true);
        same('Acme <a@acme.com>', $body['from']);
        same('Ünïcode / slash', $body['text']);
        same('2026-12-01T09:00:00+00:00', $body['scheduled_at']);
    },

    'stats passes from' => function () use ($sk) {
        respond(['status' => 200, 'body' => ['totals' => [], 'series' => []]]);
        $sk->stats(['from' => '2026-11-01', 'to' => '2026-11-25']);
        same('/v1/stats?from=2026-11-01&to=2026-11-25', requests()[0]['path']);
    },

    'errors' => function () use ($sk) {
        respond(['status' => 400, 'body' => ['error' => [
            'type' => 'invalid_request_error', 'code' => 'invalid_parameter', 'message' => 'Bad to.', 'param' => 'to',
        ]]]);
        $e = raises(SendfernException::class, fn () => $sk->emails->send(['from' => 'a@acme.com', 'to' => 'x']));
        same([400, 'invalid_request_error', 'invalid_parameter', 'to', 'Bad to.'],
            [$e->status, $e->type, $e->errorCode, $e->param, $e->getMessage()]);
    },

    'non-JSON error body' => function () use ($sk) {
        respond(['status' => 502, 'body' => '<html>Bad gateway</html>']);
        $e = raises(SendfernException::class, fn () => $sk->emails->send(['to' => 'b@x.io']));
        same([502, 'unexpected_response'], [$e->status, $e->errorCode]);
    },

    'network error' => function () {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $closed = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);
        $client = new Sendfern('sk_test_x', "http://127.0.0.1:$closed", maxRetries: 0);
        $e = raises(SendfernException::class, fn () => $client->domains->list());
        same([0, 'network_error'], [$e->status, $e->errorCode]);
    },

    'retries only when safe' => function () use ($sk) {
        $down = ['status' => 503, 'body' => ['error' => ['message' => 'down']], 'headers' => ['Retry-After' => '0']];
        respond($down, $down, ['status' => 200, 'body' => ['data' => [], 'has_more' => false, 'next' => null]]);
        $sk->emails->list(['status' => 'sent']);
        same(3, count(requests()), 'GET is retried');

        respond($down, $down, $down);
        raises(SendfernException::class, fn () => $sk->emails->send(['to' => 'b@x.io', 'text' => 't']));
        same(1, count(requests()), 'POST without a key is not retried');

        respond($down, ['status' => 201, 'body' => ['id' => 'em_2']]);
        same('em_2', $sk->emails->send(['to' => 'b@x.io'], 'k-1')['id']);
        same(2, count(requests()), 'POST with a key is retried');

        respond(['status' => 429, 'body' => [], 'headers' => ['Retry-After' => '0']], ['status' => 201, 'body' => ['id' => 'em_3']]);
        same('em_3', $sk->emails->send(['to' => 'b@x.io'])['id']);
        same(2, count(requests()), '429 is retried for any method');
    },

    'paginate and encoding' => function () use ($sk, $base) {
        respond(
            ['status' => 200, 'body' => ['data' => [['id' => 'em_1'], ['id' => 'em_2']], 'has_more' => true, 'next' => "$base/v1/emails?cursor=2&status=sent"]],
            ['status' => 200, 'body' => ['data' => [['id' => 'em_3']], 'has_more' => false, 'next' => null]],
        );
        $ids = [];
        foreach ($sk->paginate($sk->emails->list(...), ['status' => 'sent', 'tag' => null, 'q' => '']) as $email) {
            $ids[] = $email['id'];
        }
        same(['em_1', 'em_2', 'em_3'], $ids);
        same('/v1/emails?status=sent', requests()[0]['path']);
        same('/v1/emails?cursor=2&status=sent', requests()[1]['path']);

        respond(['status' => 200, 'body' => ['data' => [], 'has_more' => false]]);
        $contacts = iterator_to_array($sk->paginate($sk->contacts->list(...), 'aud_1', ['status' => 'subscribed']));
        same([], $contacts);
        same('/v1/audiences/aud_1/contacts?status=subscribed', requests()[0]['path']);

        respond(['status' => 204]);
        $sk->domains->remove('dom_1/../x');
        same('/v1/domains/dom_1%2F..%2Fx', requests()[0]['path']);
    },

    'empty bodies are JSON objects' => function () use ($sk) {
        respond(['status' => 200, 'body' => ['id' => 'bc_1']], ['status' => 200, 'body' => []]);
        $sk->broadcasts->send('bc_1');
        $sk->templates->render('tpl_1');
        same('{}', requests()[0]['body']);
        same('{"variables":{}}', requests()[1]['body']);
    },

    'query values' => function () {
        same('/v1/x?a=true&b=false&c=a%20b%2Bc', Resource::withQuery('/v1/x', ['a' => true, 'b' => false, 'c' => 'a b+c', 'd' => null]));
    },

    'verify webhook' => function () {
        $body = '{"type":"email.delivered"}';
        $t = 1_800_000_000;
        $header = "t=$t,v1=" . hash_hmac('sha256', "$t.$body", 'whsec_x');
        check(Webhook::verify('whsec_x', $header, $body, now: $t), 'valid signature');
        check(!Webhook::verify('whsec_y', $header, $body, now: $t), 'wrong secret');
        check(!Webhook::verify('whsec_x', $header, $body . ' ', now: $t), 'changed body');
        check(!Webhook::verify('whsec_x', $header, $body, now: $t + 301), 'too old');
        check(!Webhook::verify('whsec_x', 'garbage', $body), 'garbage header');
        check(!Webhook::verify('whsec_x', null, $body), 'missing header');
    },
];

$failed = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "ok    $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL  $name\n      " . $e->getMessage() . "\n";
    }
}
echo $failed ? "\n$failed of " . count($tests) . " failed\n" : "\nAll " . count($tests) . " passed\n";
exit($failed ? 1 : 0);
