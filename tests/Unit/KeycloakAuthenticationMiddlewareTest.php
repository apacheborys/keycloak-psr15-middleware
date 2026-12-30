<?php

declare(strict_types=1);

namespace Apacheborys\KeycloakPsr15\Tests\Unit;

use Apacheborys\KeycloakBridgeCore\Callsign\CallsignValuePrefixer;
use Apacheborys\KeycloakBridgeCore\Config\UserEntityConfig;
use Apacheborys\KeycloakBridgeCore\Jwt\AcceptedToken;
use Apacheborys\KeycloakBridgeCore\Jwt\FailureReason;
use Apacheborys\KeycloakBridgeCore\Jwt\JwtRequestAuthenticator;
use Apacheborys\KeycloakPhpClient\Exception\KeycloakAuthorizationException;
use Apacheborys\KeycloakPhpClient\Exception\KeycloakErrorContext;
use Apacheborys\KeycloakPhpClient\Exception\KeycloakInvalidResponseException;
use Apacheborys\KeycloakPhpClient\Exception\KeycloakRateLimitException;
use Apacheborys\KeycloakPhpClient\Exception\KeycloakTransportException;
use Apacheborys\KeycloakPsr15\KeycloakAuthenticationMiddleware;
use Apacheborys\KeycloakPsr15\Tests\Stub\AppUser;
use Apacheborys\KeycloakPsr15\Tests\Stub\FixedAcceptance;
use Apacheborys\KeycloakPsr15\Tests\Stub\RecordingHandler;
use Apacheborys\KeycloakPsr15\Tests\Stub\Tokens;
use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

final class KeycloakAuthenticationMiddlewareTest extends TestCase
{
    private RecordingHandler $next;

    protected function setUp(): void
    {
        $this->next = new RecordingHandler();
    }

    public function testAcceptedRequestGoesOnWithTheToken(): void
    {
        $response = $this->middleware()->process(self::request('Bearer ' . Tokens::access()), $this->next);

        self::assertSame(204, $response->getStatusCode());
        $token = $this->next->request?->getAttribute(AcceptedToken::class);
        self::assertInstanceOf(AcceptedToken::class, $token);
        self::assertSame('42', $token->getIdentifier(), 'the callsign is stripped');
        self::assertSame(['app.ROLE_USER'], $token->getRoles());
    }

    /**
     * @return iterable<string, array{?string, bool|Throwable, FailureReason, int}>
     */
    public static function refusals(): iterable
    {
        $good = 'Bearer ' . Tokens::access();
        $context = new KeycloakErrorContext('GET', 'https://keycloak.test/realms/demo/protocol/openid-connect/certs');

        yield 'not a JWT' => ['Bearer not-a-jwt', true, FailureReason::MalformedToken, 401];
        yield 'another issuer' => [
            'Bearer ' . Tokens::access(['iss' => 'https://evil.test/realms/demo', 'external_user_id' => 'app.1']),
            true,
            FailureReason::UnsupportedIssuer,
            401,
        ];
        yield 'forged signature' => [$good, false, FailureReason::TokenValidationFailed, 401];
        yield 'no identifier' => ['Bearer ' . Tokens::access([]), true, FailureReason::IdentifierClaimMissing, 401];
        yield 'Keycloak refuses the client' => [
            $good,
            new KeycloakAuthorizationException($context),
            FailureReason::KeycloakAuthorizationFailed,
            403,
        ];
        yield 'Keycloak rate limit' => [
            $good,
            new KeycloakRateLimitException($context),
            FailureReason::KeycloakRateLimited,
            429,
        ];
        yield 'Keycloak answers nonsense' => [
            $good,
            new KeycloakInvalidResponseException($context),
            FailureReason::KeycloakInvalidResponse,
            502,
        ];
        yield 'Keycloak down' => [
            $good,
            new KeycloakTransportException($context),
            FailureReason::KeycloakUnavailable,
            503,
        ];
    }

    #[DataProvider('refusals')]
    public function testRefusalAnswersAsTheOtherAdapters(
        ?string $header,
        bool|Throwable $acceptance,
        FailureReason $reason,
        int $status,
    ): void {
        $response = $this->middleware($acceptance)->process(self::request($header), $this->next);

        self::assertNull($this->next->request, 'a refused request does not go on');
        self::assertRefusal($response, $status, $reason->value);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function noBearerToken(): iterable
    {
        yield 'no header' => [null];
        yield 'another scheme' => ['Basic dXNlcjpwYXNz'];
        yield 'an empty bearer' => ['Bearer   '];
    }

    #[DataProvider('noBearerToken')]
    public function testNoBearerTokenAsksForAuthenticationAsTheOtherAdapters(?string $header): void
    {
        foreach ([true, false] as $expose) {
            $response = $this->middleware(true, $expose)->process(self::request($header), $this->next);

            self::assertNull($this->next->request, 'a request without a token does not go on');
            self::assertSame(401, $response->getStatusCode());
            self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
            self::assertSame('{"message":"Authentication required."}', (string) $response->getBody());
        }
    }

    #[DataProvider('refusals')]
    public function testHiddenInfrastructureStatusIsAlways401(
        ?string $header,
        bool|Throwable $acceptance,
        FailureReason $reason,
        int $exposedStatus,
    ): void {
        self::assertSame($exposedStatus, $reason->statusCode(), 'the data set is the exposed one');

        $response = $this->middleware($acceptance, false)->process(self::request($header), $this->next);

        self::assertRefusal($response, 401, $reason->value);
    }

    public function testIdentityIsResolvedAndSet(): void
    {
        $seen = [];
        $middleware = $this->middleware()->withIdentity(
            'identity',
            static function (AcceptedToken $token, ServerRequestInterface $request) use (&$seen): AppUser {
                $seen = [$token->getIdentifier(), $request->getAttribute(AcceptedToken::class) === $token];

                return new AppUser($token->getIdentifier());
            },
        );

        $middleware->process(self::request('Bearer ' . Tokens::access()), $this->next);

        self::assertSame(['42', true], $seen, 'the resolver gets the token, and the request already carries it');
        $identity = $this->next->request?->getAttribute('identity');
        self::assertInstanceOf(AppUser::class, $identity);
        self::assertSame('42', $identity->getId());
    }

    public function testNoLocalUserIsRefused(): void
    {
        $middleware = $this->middleware()->withIdentity('identity', static fn(): ?object => null);

        $response = $middleware->process(self::request('Bearer ' . Tokens::access()), $this->next);

        self::assertNull($this->next->request);
        self::assertRefusal($response, 401, 'local_user_not_found');
        self::assertSame('local_user_not_found', KeycloakAuthenticationMiddleware::LOCAL_USER_NOT_FOUND);
    }

    public function testWithIdentityKeepsTheExposureSetting(): void
    {
        $context = new KeycloakErrorContext('GET', 'https://keycloak.test');
        $hidden = $this->middleware(new KeycloakTransportException($context), false)
            ->withIdentity('identity', static fn(): object => new AppUser());

        $response = $hidden->process(self::request('Bearer ' . Tokens::access()), $this->next);

        self::assertRefusal($response, 401, 'keycloak_unavailable');
    }

    public function testInfrastructureStatusIsExposedByDefault(): void
    {
        $context = new KeycloakErrorContext('GET', 'https://keycloak.test');
        $middleware = new KeycloakAuthenticationMiddleware(
            $this->authenticator(new KeycloakTransportException($context)),
            new Psr17Factory(),
            new Psr17Factory(),
        );

        $response = $middleware->process(self::request('Bearer ' . Tokens::access()), $this->next);

        self::assertRefusal($response, 503, 'keycloak_unavailable');
    }

    public function testResolverInTheConstructorSetsTheDefaultAttribute(): void
    {
        $middleware = new KeycloakAuthenticationMiddleware(
            $this->authenticator(),
            new Psr17Factory(),
            new Psr17Factory(),
            resolveIdentity: static fn(AcceptedToken $token): object => new AppUser($token->getIdentifier()),
        );

        $middleware->process(self::request('Bearer ' . Tokens::access()), $this->next);

        self::assertInstanceOf(AppUser::class, $this->next->request?->getAttribute('identity'));
    }

    public function testRefusesABlankAttribute(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->middleware()->withIdentity(' ', static fn(): ?object => null);
    }

    private static function assertRefusal(ResponseInterface $response, int $status, string $reason): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            '{"message":"Authentication failed.","reason":"' . $reason . '"}',
            (string) $response->getBody(),
        );
    }

    private static function request(?string $authorization): ServerRequestInterface
    {
        $request = new ServerRequest('GET', 'https://app.test/api/me');

        return $authorization === null ? $request : $request->withHeader('Authorization', $authorization);
    }

    private function middleware(
        bool|Throwable $acceptance = true,
        bool $expose = true,
    ): KeycloakAuthenticationMiddleware {
        return new KeycloakAuthenticationMiddleware(
            $this->authenticator($acceptance),
            new Psr17Factory(),
            new Psr17Factory(),
            $expose,
        );
    }

    private function authenticator(bool|Throwable $acceptance = true): JwtRequestAuthenticator
    {
        return new JwtRequestAuthenticator(
            jwtAcceptanceService: new FixedAcceptance($acceptance),
            allowedIssuers: [Tokens::ISSUER],
            allowedAudiences: ['app-api'],
            userEntityConfigs: [
                new UserEntityConfig(
                    realm: 'demo',
                    className: AppUser::class,
                    attributesMap: [[
                        'property' => 'id',
                        'attribute_name' => 'external_user_id',
                        'jwt_claim_name' => 'external_user_id',
                        'create_if_missing' => true,
                    ]],
                ),
            ],
            callsignValuePrefixer: new CallsignValuePrefixer('app'),
        );
    }
}
