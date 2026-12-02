<?php

declare(strict_types=1);

namespace Sendfern\Resources;

final class Broadcasts extends Crud
{
    protected const PATH = '/v1/broadcasts';

    public function create(array $body): array
    {
        return parent::create(self::email($body));
    }

    public function checks(string $id): array
    {
        return $this->client->request('POST', self::PATH . '/' . self::q($id) . '/checks');
    }

    /** Send now, or at $scheduledAt (up to 30 days ahead). */
    public function send(string $id, \DateTimeInterface|string|null $scheduledAt = null): array
    {
        $body = [];
        if ($scheduledAt !== null && $scheduledAt !== '') {
            $body['scheduled_at'] = $scheduledAt instanceof \DateTimeInterface
                ? $scheduledAt->format(DATE_ATOM)
                : $scheduledAt;
        }
        return $this->client->request('POST', self::PATH . '/' . self::q($id) . '/send', $body);
    }

    public function cancel(string $id): array
    {
        return $this->client->request('POST', self::PATH . '/' . self::q($id) . '/cancel');
    }

    public function test(string $id, string $to): array
    {
        return $this->client->request('POST', self::PATH . '/' . self::q($id) . '/test', ['to' => $to]);
    }
}
