<?php

declare(strict_types=1);

namespace Sendfern\Resources;

final class Domains extends Crud
{
    protected const PATH = '/v1/domains';

    public function verify(string $id): array
    {
        return $this->client->request('POST', self::PATH . '/' . self::q($id) . '/verify');
    }
}
