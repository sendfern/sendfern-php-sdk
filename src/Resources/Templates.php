<?php

declare(strict_types=1);

namespace Sendfern\Resources;

final class Templates extends Crud
{
    protected const PATH = '/v1/templates';

    public function render(string $id, array $variables = []): array
    {
        // An empty array would encode as [], and the API expects an object.
        return $this->client->request('POST', self::PATH . '/' . self::q($id) . '/render', [
            'variables' => $variables ?: new \stdClass(),
        ]);
    }
}
