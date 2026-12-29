<?php

declare(strict_types=1);

namespace Apacheborys\KeycloakPsr15;

use Apacheborys\KeycloakBridgeCore\Events\WebhookRequestHandler;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The signed Keycloak events webhook as a PSR-15 handler, on the core's WebhookRequestHandler
 * (keycloak-cluster TDD-006 §4.3.2). Route POST requests of keycloak-event-delivery to it, with no CSRF or session
 * middleware: the signature authenticates the request.
 *
 * The body is read from the stream up to one byte over the core's 64 KiB bound, so a body without a declared
 * length (chunked) is refused as too large without being read whole.
 */
final readonly class KeycloakWebhookHandler implements RequestHandlerInterface
{
    /** One byte over WebhookRequestHandler's 64 KiB bound: enough for it to refuse a longer body. */
    private const int READ_LIMIT = 65_537;

    private const int CHUNK = 8_192;

    public function __construct(
        private WebhookRequestHandler $handler,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
    ) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $outcome = $this->handler->handle(
            self::header($request, 'Content-Length'),
            static fn(): string => self::read($request->getBody()),
            self::header($request, WebhookRequestHandler::SIGNATURE_HEADER),
            self::header($request, WebhookRequestHandler::EVENT_ID_HEADER),
        );

        return JsonResponse::create(
            $this->responseFactory,
            $this->streamFactory,
            $outcome->getStatusCode(),
            $outcome->getBody(),
        );
    }

    private static function header(ServerRequestInterface $request, string $name): ?string
    {
        return $request->hasHeader($name) ? $request->getHeaderLine($name) : null;
    }

    private static function read(StreamInterface $body): string
    {
        if ($body->isSeekable()) {
            $body->rewind();
        }

        $read = '';
        while (!$body->eof() && strlen($read) < self::READ_LIMIT) {
            $chunk = $body->read(min(self::CHUNK, self::READ_LIMIT - strlen($read)));
            if ($chunk === '') {
                break;
            }

            $read .= $chunk;
        }

        return $read;
    }
}
