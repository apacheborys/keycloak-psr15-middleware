<?php

declare(strict_types=1);

namespace Apacheborys\KeycloakPsr15\Tests\Stub;

use Apacheborys\KeycloakPhpClient\Service\KeycloakJwtAcceptanceServiceInterface;
use Override;
use Throwable;

/**
 * The client's acceptance check with a fixed answer: true, false, or an exception (a Keycloak failure).
 */
final readonly class FixedAcceptance implements KeycloakJwtAcceptanceServiceInterface
{
    public function __construct(private bool|Throwable $result = true) {}

    #[Override]
    public function verifyJwt(string $jwt, array $allowedIssuers, array $allowedAudiences): bool
    {
        if ($this->result instanceof Throwable) {
            throw $this->result;
        }

        return $this->result;
    }
}
