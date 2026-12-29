<?php

declare(strict_types=1);

namespace Apacheborys\KeycloakPsr15\Tests\Stub;

/**
 * Unsigned access tokens with the claims the core checks; FixedAcceptance stands in for the signature check.
 */
final class Tokens
{
    public const string ISSUER = 'https://keycloak.test/realms/demo';

    /**
     * @param array<string, mixed> $claims
     */
    public static function access(array $claims = ['external_user_id' => 'app.42']): string
    {
        $now = time();
        $payload = [
            'exp' => $now + 3600,
            'iat' => $now - 60,
            'jti' => '6ed6bdad-4a6f-4e4e-a2b9-8ebf6f354be1',
            'iss' => self::ISSUER,
            'aud' => ['app-api'],
            'sub' => '8fb97efd-f1f8-4728-a8e7-84037d2bc688',
            'typ' => 'Bearer',
            'azp' => 'app',
            'acr' => 1,
            'realm_access' => ['roles' => ['app.ROLE_USER']],
            'resource_access' => ['account' => ['roles' => []]],
            'scope' => 'openid profile email',
            'email_verified' => true,
            'preferred_username' => 'user-42',
            'clientHost' => '127.0.0.1',
            'clientAddress' => '127.0.0.1',
            'client_id' => 'app',
            ...$claims,
        ];

        return self::segment(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'k1'])
            . '.' . self::segment($payload) . '.signature';
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function segment(array $data): string
    {
        return rtrim(strtr(base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }
}
