<?php

declare(strict_types=1);

namespace Sendfern;

final class Webhook
{
    /**
     * Check X-Sendfern-Signature (`t=<unix>,v1=<hex>`): HMAC-SHA256 of `t.body`
     * with the endpoint's secret, and no older than $toleranceSeconds.
     * Pass the body exactly as it arrived (file_get_contents('php://input')).
     */
    public static function verify(
        string $secret,
        ?string $header,
        string $rawBody,
        int $toleranceSeconds = 300,
        ?int $now = null,
    ): bool {
        $parts = [];
        foreach (explode(',', $header ?? '') as $pair) {
            $kv = explode('=', $pair, 2);
            if (count($kv) !== 2) {
                return false;
            }
            $parts[$kv[0]] = $kv[1];
        }
        if (!isset($parts['t'], $parts['v1']) || !preg_match('/^\d+$/', $parts['t'])) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $parts['t']) > $toleranceSeconds) {
            return false;
        }
        $expected = hash_hmac('sha256', $parts['t'] . '.' . $rawBody, $secret);
        return hash_equals($expected, $parts['v1']);
    }
}
