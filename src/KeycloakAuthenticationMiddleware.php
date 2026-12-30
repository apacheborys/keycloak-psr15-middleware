<?php

declare(strict_types=1);

namespace Apacheborys\KeycloakPsr15;

use Apacheborys\KeycloakBridgeCore\Jwt\AcceptedToken;
use Apacheborys\KeycloakBridgeCore\Jwt\FailureReason;
use Apacheborys\KeycloakBridgeCore\Jwt\JwtAuthenticationFailure;
use Apacheborys\KeycloakBridgeCore\Jwt\JwtRequestAuthenticator;
use Closure;
use InvalidArgumentException;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Accepts a request with a Keycloak access token, or answers the refusal as the Symfony bundle and the Laravel
 * bridge do: `{"message": "Authentication failed.", "reason": "<code>"}` with the core's status code
 * (keycloak-cluster TDD-006 §4.3.1). A request without a bearer token gets `{"message": "Authentication
 * required."}` (401), as their entry point and guard answer it.
 *
 * An accepted request goes on with the attribute `AcceptedToken::class`. withIdentity() also sets an identity of
 * the app's choice. The core's authenticator logs refusals (reason and token fingerprint, never the token), so
 * this class logs nothing.
 */
final readonly class KeycloakAuthenticationMiddleware implements MiddlewareInterface
{
    /** The reason when withIdentity()'s resolver finds no local user; the Laravel bridge uses the same code. */
    public const string LOCAL_USER_NOT_FOUND = 'local_user_not_found';

    /**
     * @param (Closure(AcceptedToken, ServerRequestInterface): ?object)|null $resolveIdentity
     */
    public function __construct(
        private JwtRequestAuthenticator $authenticator,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        private bool $exposeInfrastructureFailureStatus = true,
        private ?Closure $resolveIdentity = null,
        private string $identityAttribute = 'identity',
    ) {
        if (trim($identityAttribute) === '') {
            throw new InvalidArgumentException('The identity attribute name must not be blank.');
        }
    }

    /**
     * A copy that also sets $attribute to the object $resolve returns for the token. When it returns null, the
     * request is refused with `local_user_not_found` (401).
     *
     * @param Closure(AcceptedToken, ServerRequestInterface): ?object $resolve
     */
    public function withIdentity(string $attribute, Closure $resolve): self
    {
        return new self(
            $this->authenticator,
            $this->responseFactory,
            $this->streamFactory,
            $this->exposeInfrastructureFailureStatus,
            $resolve,
            $attribute,
        );
    }

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            $token = $this->authenticator->authenticate(
                $request->hasHeader('Authorization') ? $request->getHeaderLine('Authorization') : null,
            );
        } catch (JwtAuthenticationFailure $failure) {
            if ($failure->getReason() === FailureReason::TokenNotProvided) {
                return JsonResponse::create(
                    $this->responseFactory,
                    $this->streamFactory,
                    401,
                    ['message' => 'Authentication required.'],
                );
            }

            return $this->refuse(
                $failure->getReason()->value,
                $failure->statusCode($this->exposeInfrastructureFailureStatus),
            );
        }

        $request = $request->withAttribute(AcceptedToken::class, $token);
        if ($this->resolveIdentity !== null) {
            $identity = ($this->resolveIdentity)($token, $request);
            if ($identity === null) {
                return $this->refuse(self::LOCAL_USER_NOT_FOUND, 401);
            }

            $request = $request->withAttribute($this->identityAttribute, $identity);
        }

        return $handler->handle($request);
    }

    private function refuse(string $reason, int $status): ResponseInterface
    {
        return JsonResponse::create(
            $this->responseFactory,
            $this->streamFactory,
            $status,
            ['message' => 'Authentication failed.', 'reason' => $reason],
        );
    }
}
