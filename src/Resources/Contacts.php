<?php

declare(strict_types=1);

namespace Sendfern\Resources;

final class Contacts extends Resource
{
    /** Creates the contact, or updates the one with that email. */
    public function upsert(string $audienceId, array $contact): array
    {
        return $this->client->request('POST', '/v1/audiences/' . self::q($audienceId) . '/contacts', $contact);
    }

    public function list(string $audienceId, array $params = []): array
    {
        return $this->client->request(
            'GET',
            self::withQuery('/v1/audiences/' . self::q($audienceId) . '/contacts', $params),
        );
    }

    public function get(string $id): array
    {
        return $this->client->request('GET', '/v1/contacts/' . self::q($id));
    }

    public function update(string $id, array $body): array
    {
        return $this->client->request('PATCH', '/v1/contacts/' . self::q($id), $body);
    }

    public function remove(string $id): void
    {
        $this->client->request('DELETE', '/v1/contacts/' . self::q($id));
    }
}
