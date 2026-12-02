<?php

declare(strict_types=1);

namespace Sendfern\Resources;

final class Emails extends Resource
{
    public function send(array $email, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/v1/emails', self::email($email), $idempotencyKey);
    }

    /** 1 to 100 emails in one request. */
    public function batch(array $emails, ?string $idempotencyKey = null): array
    {
        return $this->client->request(
            'POST',
            '/v1/emails/batch',
            array_map(static fn (array $e): array => self::email($e), array_values($emails)),
            $idempotencyKey,
        );
    }

    public function get(string $id): array
    {
        return $this->client->request('GET', '/v1/emails/' . self::q($id));
    }

    public function list(array $params = []): array
    {
        return $this->client->request('GET', self::withQuery('/v1/emails', $params));
    }

    public function cancel(string $id): array
    {
        return $this->client->request('POST', '/v1/emails/' . self::q($id) . '/cancel');
    }

    public function resend(string $id): array
    {
        return $this->client->request('POST', '/v1/emails/' . self::q($id) . '/resend');
    }
}
