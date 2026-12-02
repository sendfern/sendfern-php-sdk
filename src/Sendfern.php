<?php

declare(strict_types=1);

namespace Sendfern;

use Sendfern\Resources\ApiKeys;
use Sendfern\Resources\Audiences;
use Sendfern\Resources\Broadcasts;
use Sendfern\Resources\Contacts;
use Sendfern\Resources\Domains;
use Sendfern\Resources\Emails;
use Sendfern\Resources\Resource;
use Sendfern\Resources\Suppressions;
use Sendfern\Resources\Templates;
use Sendfern\Resources\Webhooks;

/**
 * `new Sendfern($apiKey)`. The key can come from SENDFERN_API_KEY. The base URL
 * (or SENDFERN_BASE_URL) defaults to https://api.sendfern.com.
 */
final class Sendfern
{
    public const VERSION = '0.1.1';
    public const DEFAULT_BASE_URL = 'https://api.sendfern.com';

    public readonly string $baseUrl;
    public readonly Emails $emails;
    public readonly Domains $domains;
    public readonly Templates $templates;
    public readonly Audiences $audiences;
    public readonly Contacts $contacts;
    public readonly Broadcasts $broadcasts;
    public readonly Suppressions $suppressions;
    public readonly Webhooks $webhooks;
    public readonly ApiKeys $apiKeys;

    private readonly string $apiKey;

    public function __construct(
        ?string $apiKey = null,
        ?string $baseUrl = null,
        private readonly float $timeout = 30.0,
        private readonly int $maxRetries = 2,
    ) {
        $apiKey = $apiKey ?: (getenv('SENDFERN_API_KEY') ?: null);
        if (!$apiKey) {
            throw new \InvalidArgumentException(
                'Pass an API key (sk_live_... or sk_test_...) or set SENDFERN_API_KEY.'
            );
        }
        if (!\function_exists('curl_init')) {
            throw new \RuntimeException('The Sendfern SDK needs the curl extension.');
        }
        $this->apiKey = $apiKey;
        $baseUrl = $baseUrl ?: (getenv('SENDFERN_BASE_URL') ?: self::DEFAULT_BASE_URL);
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->emails = new Emails($this);
        $this->domains = new Domains($this);
        $this->templates = new Templates($this);
        $this->audiences = new Audiences($this);
        $this->contacts = new Contacts($this);
        $this->broadcasts = new Broadcasts($this);
        $this->suppressions = new Suppressions($this);
        $this->webhooks = new Webhooks($this);
        $this->apiKeys = new ApiKeys($this);
    }

    /** `stats(['from' => '2026-11-01', 'to' => '2026-11-25'])`. */
    public function stats(array $params = []): array
    {
        return $this->request('GET', Resource::withQuery('/v1/stats', $params));
    }

    public function usage(): array
    {
        return $this->request('GET', '/v1/usage');
    }

    /**
     * Every item of every page:
     * `foreach ($sendfern->paginate($sendfern->emails->list(...), ['status' => 'bounced']) as $email)`.
     * The arguments after the list method are passed to it, so
     * `paginate($sendfern->contacts->list(...), 'aud_...')` works too.
     */
    public function paginate(callable $listPage, mixed ...$args): \Generator
    {
        $page = $listPage(...$args);
        while (true) {
            yield from $page['data'];
            if (empty($page['has_more']) || empty($page['next'])) {
                return;
            }
            $url = parse_url((string) $page['next']);
            $path = ($url['path'] ?? '/') . (isset($url['query']) ? '?' . $url['query'] : '');
            $page = $this->request('GET', $path);
        }
    }

    /**
     * One call. 429, 5xx and network errors are retried with backoff, but a POST
     * only with an idempotency key, so a retry never sends twice.
     */
    public function request(string $method, string $path, mixed $body = null, ?string $idempotencyKey = null): mixed
    {
        $method = strtoupper($method);
        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: application/json',
            'User-Agent: sendfern-php/' . self::VERSION,
            'Expect:',
        ];
        $data = null;
        if ($body !== null) {
            $data = $body === []
                ? '{}'
                : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $headers[] = 'Content-Type: application/json';
        }
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }
        $safe = $method !== 'POST' || ($idempotencyKey !== null && $idempotencyKey !== '');

        for ($attempt = 0; ; $attempt++) {
            [$status, $raw, $retryAfter, $error] = $this->send($method, $path, $headers, $data);
            if ($error !== null) {
                if ($safe && $attempt < $this->maxRetries) {
                    self::wait(self::backoff($attempt));
                    continue;
                }
                throw new SendfernException('api_error', 'network_error', 'Could not reach Sendfern: ' . $error, null, 0);
            }
            if ($status >= 200 && $status < 300) {
                if ($status === 204 || $raw === '') {
                    return null;
                }
                try {
                    return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    throw new SendfernException('api_error', 'unexpected_response', "Unexpected response ($status)", null, $status);
                }
            }
            if (($status === 429 || ($status >= 500 && $safe)) && $attempt < $this->maxRetries) {
                self::wait(is_numeric($retryAfter) ? (float) $retryAfter : self::backoff($attempt));
                continue;
            }
            $decoded = json_decode($raw, true);
            $err = is_array($decoded) && is_array($decoded['error'] ?? null) ? $decoded['error'] : [];
            throw new SendfernException(
                (string) ($err['type'] ?? 'api_error'),
                (string) ($err['code'] ?? 'unexpected_response'),
                (string) ($err['message'] ?? "Unexpected response ($status)"),
                isset($err['param']) ? (string) $err['param'] : null,
                $status,
            );
        }
    }

    /** @return array{0: int, 1: string, 2: ?string, 3: ?string} status, body, Retry-After, network error */
    private function send(string $method, string $path, array $headers, ?string $data): array
    {
        $retryAfter = null;
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => (int) ($this->timeout * 1000),
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$retryAfter): int {
                if (stripos($line, 'retry-after:') === 0) {
                    $retryAfter = trim(substr($line, 12));
                }
                return strlen($line);
            },
        ]);
        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }
        $raw = curl_exec($ch);
        if ($raw === false) {
            return [0, '', null, curl_error($ch)];
        }
        return [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), (string) $raw, $retryAfter, null];
    }

    private static function backoff(int $attempt): float
    {
        return min(8.0, 0.5 * 2 ** $attempt) * (0.5 + mt_rand() / mt_getrandmax() / 2);
    }

    private static function wait(float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int) ($seconds * 1_000_000));
        }
    }
}
