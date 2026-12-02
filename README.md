# Sendfern for PHP

The official PHP client for the [Sendfern](https://sendfern.com) email API.
Send transactional email, manage domains, and run newsletters from PHP 8.1+.
It needs only the curl extension, which nearly every PHP install has.

- [Documentation](https://sendfern.com/docs/sdks/php)
- [API reference](https://sendfern.com/docs/api)

## Install

```bash
composer require sendfern/sendfern
```

## Quickstart

Create an API key in the dashboard, then:

```php
<?php

require 'vendor/autoload.php';

use Sendfern\Sendfern;

$sendfern = new Sendfern('sk_live_...'); // or set SENDFERN_API_KEY

$email = $sendfern->emails->send([
    'from' => 'Acme <hello@acme.com>',
    'to' => 'user@example.com',
    'subject' => 'Welcome to Acme',
    'html' => '<p>Thanks for signing up.</p>',
], idempotencyKey: "welcome-{$user->id}");

echo $email['id']; // em_...
```

The From address must be on a domain you have verified. A test key
(`sk_test_...`) accepts the same calls but sends nothing, so you can try the
API before your domain is ready.

## Configuration

| Argument | Environment variable | Default |
|---|---|---|
| `apiKey` | `SENDFERN_API_KEY` | required |
| `baseUrl` | `SENDFERN_BASE_URL` | `https://api.sendfern.com` |
| `timeout` | | 30 seconds per attempt |
| `maxRetries` | | 2 |

## Resources

Methods take and return arrays with the API's field names.

| Resource | Methods |
|---|---|
| `emails` | `send`, `batch`, `get`, `list`, `cancel`, `resend` |
| `domains` | `create(['name' => ...])`, `list`, `get`, `verify`, `update` (tracking), `remove` |
| `templates` | `create`, `list`, `get`, `update`, `remove`, `render($id, $variables)` |
| `audiences`, `contacts` | create, list, get, update, remove; `contacts->upsert($audienceId, ['email' => ...])` |
| `broadcasts` | create, list, get, update, remove, `checks`, `send($id, $scheduledAt)`, `cancel`, `test($id, $to)` |
| `suppressions`, `webhooks`, `apiKeys` | the same operations as the API |
| `stats(['from' => ..., 'to' => ...])`, `usage()` | sending statistics and plan usage |

Send with a stored template:

```php
$sendfern->emails->send([
    'from' => 'Acme <hello@acme.com>',
    'to' => 'user@example.com',
    'template_id' => 'tpl_...',
    'variables' => ['first_name' => 'Jane'],
]);
```

Walk every page of a list:

```php
foreach ($sendfern->paginate($sendfern->emails->list(...), ['status' => 'bounced']) as $email) {
    echo $email['to'][0], "\n";
}
```

## Errors and retries

A failed call throws `Sendfern\SendfernException` with the API's `type`,
`errorCode` and `param`, the message, and the HTTP `status` (0 when the API
could not be reached).

```php
use Sendfern\SendfernException;

try {
    $sendfern->emails->send([...]);
} catch (SendfernException $e) {
    echo $e->status, ' ', $e->errorCode, ' ', $e->getMessage();
}
```

Rate limits (429) are retried for every method, honouring `Retry-After`.
Server errors (5xx) and network errors are retried twice with backoff, but a
POST only when it has an idempotency key, so a retry can never send the same
email twice.

## Verify webhooks

Sendfern signs every webhook with the endpoint's secret. Check the signature
against the raw request body before you trust the payload:

```php
use Sendfern\Webhook;

$rawBody = file_get_contents('php://input');
if (!Webhook::verify($secret, $_SERVER['HTTP_X_SENDFERN_SIGNATURE'] ?? null, $rawBody)) {
    http_response_code(400);
    exit;
}
$event = json_decode($rawBody, true);
```

Signatures older than 5 minutes are refused (`toleranceSeconds`).

## Develop

```bash
php tests/run.php
```

The tests run against PHP's built-in web server and never touch the network.

## License

MIT
