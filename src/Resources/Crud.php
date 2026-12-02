<?php

declare(strict_types=1);

namespace Sendfern\Resources;

abstract class Crud extends Resource
{
    protected const PATH = '';

    public function create(array $body): array
    {
        return $this->client->request('POST', static::PATH, $body);
    }

    public function list(array $params = []): array
    {
        return $this->client->request('GET', self::withQuery(static::PATH, $params));
    }

    public function get(string $id): array
    {
        return $this->client->request('GET', static::PATH . '/' . self::q($id));
    }

    public function update(string $id, array $body): array
    {
        return $this->client->request('PATCH', static::PATH . '/' . self::q($id), $body);
    }

    public function remove(string $id): void
    {
        $this->client->request('DELETE', static::PATH . '/' . self::q($id));
    }
}
