<?php

declare(strict_types=1);

namespace Sendfern\Resources;

/** Webhook endpoints. To check a signature, use Sendfern\Webhook::verify. */
final class Webhooks extends Crud
{
    protected const PATH = '/v1/webhooks';

    public function deliveries(string $id, array $params = []): array
    {
        return $this->client->request('GET', self::withQuery(self::PATH . '/' . self::q($id) . '/deliveries', $params));
    }

    public function test(string $id): array
    {
        return $this->client->request('POST', self::PATH . '/' . self::q($id) . '/test');
    }

    public function retry(string $id, string $deliveryId): array
    {
        return $this->client->request(
            'POST',
            self::PATH . '/' . self::q($id) . '/deliveries/' . self::q($deliveryId) . '/retry',
        );
    }
}
