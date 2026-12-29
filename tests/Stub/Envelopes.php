<?php

declare(strict_types=1);

namespace Apacheborys\KeycloakPsr15\Tests\Stub;

/**
 * Envelope v1 bodies and their keycloak-event-delivery signatures.
 */
final class Envelopes
{
    public const string SECRET = 'test-secret-0123456789';

    public static function body(string $id = 'e-1'): string
    {
        return json_encode([
            'specversion' => '1',
            'id' => $id,
            'type' => 'user.created',
            'source' => 'keycloak',
            'realm' => 'demo',
            'occurredAt' => '2026-12-29T10:00:00.000Z',
            'userId' => 'u-1',
            'origin' => ['kind' => 'admin', 'keycloakType' => 'CREATE:USER'],
        ], JSON_THROW_ON_ERROR);
    }

    public static function signature(string $body, ?int $time = null, string $secret = self::SECRET): string
    {
        $time ??= time();

        return sprintf('t=%d,v1=%s', $time, hash_hmac('sha256', $time . '.' . $body, $secret));
    }
}
