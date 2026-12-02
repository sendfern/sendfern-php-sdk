<?php

declare(strict_types=1);

namespace Sendfern\Resources;

final class Suppressions extends Resource
{
    public function create(string $email): array
    {
        return $this->client->request('POST', '/v1/suppressions', ['email' => $email]);
    }

    public function list(array $params = []): array
    {
        return $this->client->request('GET', self::withQuery('/v1/suppressions', $params));
    }

    public function remove(string $id): void
    {
        $this->client->request('DELETE', '/v1/suppressions/' . self::q($id));
    }
}
