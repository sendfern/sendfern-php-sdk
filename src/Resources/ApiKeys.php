<?php

declare(strict_types=1);

namespace Sendfern\Resources;

final class ApiKeys extends Resource
{
    public function list(array $params = []): array
    {
        return $this->client->request('GET', self::withQuery('/v1/api-keys', $params));
    }

    public function revoke(string $id): void
    {
        $this->client->request('DELETE', '/v1/api-keys/' . self::q($id));
    }
}
