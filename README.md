# Keycloak PSR-15 middleware

PSR-15 middleware for Keycloak, built on [keycloak-bridge-core](https://github.com/apacheborys/keycloak-bridge-core).
It accepts Keycloak access tokens on API requests and answers refusals with the same JSON body and status codes as
the Symfony bundle and the Laravel bridge. It also has a PSR-15 handler for the signed Keycloak events webhook. It
works in any PSR-15 stack (Yii3, Mezzio, Slim), and the Yii3 bridge builds on it. It needs no framework and no
particular PSR-7 implementation: give it your PSR-17 factories.

Design: [TDD-006](https://github.com/apacheborys/keycloak-cluster/blob/main/docs/architecture/tdd/TDD-006-psr15-middleware-psr16-and-yii3.md)
in the demo stand, [keycloak-cluster](https://github.com/apacheborys/keycloak-cluster).

## Status

Released as GitHub tags (latest: 0.1.2). The package is not on Packagist. Install it from GitHub:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/apacheborys/keycloak-psr15-middleware" },
        { "type": "vcs", "url": "https://github.com/apacheborys/keycloak-bridge-core" },
        { "type": "vcs", "url": "https://github.com/apacheborys/keycloak-php-client" }
    ],
    "require": { "apacheborys/keycloak-psr15-middleware": "^0.1" }
}
```

Requirements: PHP 8.4, keycloak-bridge-core ^0.1, ^0.2 or ^0.3, `psr/http-server-middleware`, `psr/http-factory`,
`psr/http-message`.

## Authentication

```php
use Apacheborys\KeycloakBridgeCore\Jwt\AcceptedToken;
use Apacheborys\KeycloakPsr15\KeycloakAuthenticationMiddleware;

$middleware = new KeycloakAuthenticationMiddleware(
    authenticator: $jwtRequestAuthenticator,   // keycloak-bridge-core, built from your user-entity configs
    responseFactory: $psr17,
    streamFactory: $psr17,
    exposeInfrastructureFailureStatus: true,   // false: every refusal is 401
);

// In a handler behind it:
$token = $request->getAttribute(AcceptedToken::class);   // identifier, subject, roles, raw token
```

A refused request does not reach the next handler. It gets JSON with its reason:

| Status | `reason` |
|---|---|
| 401 | `malformed_token`, `unsupported_issuer`, `token_validation_failed`, `identifier_claim_missing`, `keycloak_authentication_failed`, `local_user_not_found` |
| 403 | `keycloak_authorization_failed` |
| 429 | `keycloak_rate_limited` |
| 502 | `keycloak_invalid_response` |
| 503 | `keycloak_unavailable` |

```json
{"message": "Authentication failed.", "reason": "token_validation_failed"}
```

A request without a bearer token gets `{"message": "Authentication required."}` with 401 and no reason, as the
Symfony bundle's entry point and the Laravel guard answer it.

With `exposeInfrastructureFailureStatus: false` every refusal is 401, so a client learns nothing about Keycloak's
state; the reason is still given.

**While Keycloak is down** the middleware fails closed. A token signed with a key that is already in the cache is
still accepted. A token whose key is not cached cannot be checked: it gets 401 `token_validation_failed` once the
HTTP client gives up, so give the PSR-18 client timeouts (the stand measured this, keycloak-cluster TDD-006 §5).

### Your own user

`withIdentity()` also sets an attribute with your user, found by the token's identifier (the local id). When the
resolver returns `null`, the request is refused with `local_user_not_found`:

```php
$middleware = $middleware->withIdentity(
    'user',
    fn (AcceptedToken $token): ?User => $users->find($token->getIdentifier()),
);
```

The attribute defaults to `identity` when the resolver is given to the constructor (`resolveIdentity:`). An
exception from the resolver is not caught: it is your application's error, not a refusal.

## Events webhook

```php
use Apacheborys\KeycloakPsr15\KeycloakWebhookHandler;

$webhook = new KeycloakWebhookHandler($webhookRequestHandler, $psr17, $psr17);   // core's WebhookRequestHandler
```

Route `POST /keycloak/events` to it, without CSRF or session middleware: the signature authenticates the request.
It answers JSON: 200 `dispatched` or `duplicate`, 401 `signature_*`, 400 `malformed_envelope`, 413 `too_large`
(over 64 KiB; a body without a declared length is read only up to the bound), 500 `handler_failed`.

## Wiring

**Mezzio** (`config/pipeline.php` and routes):

```php
$app->get('/api/me', [KeycloakAuthenticationMiddleware::class, MeHandler::class]);
$app->post('/keycloak/events', KeycloakWebhookHandler::class);
```

**Slim:**

```php
$app->get('/api/me', MeAction::class)->add($container->get(KeycloakAuthenticationMiddleware::class));
$app->post('/keycloak/events', fn ($request) => $container->get(KeycloakWebhookHandler::class)->handle($request));
```

Register both classes in your container with the core's services. **Yii3**: use
[yii3-keycloak-bridge](https://github.com/apacheborys/yii3-keycloak-bridge), which wires them for you.

## License

MIT, see [LICENSE](LICENSE).
