<?php

declare(strict_types=1);

namespace Apacheborys\KeycloakPsr15\Tests\Unit;

use Apacheborys\KeycloakBridgeCore\Events\KeycloakEventHandler;
use Apacheborys\KeycloakBridgeCore\Events\Psr14EventSink;
use Apacheborys\KeycloakBridgeCore\Events\WebhookRequestHandler;
use Apacheborys\KeycloakPhpClient\Cache\InMemoryCachePool;
use Apacheborys\KeycloakPhpClient\Event\KeycloakEvent;
use Apacheborys\KeycloakPhpClient\Webhook\WebhookSignatureVerifier;
use Apacheborys\KeycloakPsr15\KeycloakWebhookHandler;
use Apacheborys\KeycloakPsr15\Tests\Stub\Envelopes;
use Apacheborys\KeycloakPsr15\Tests\Stub\RecordingDispatcher;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

final class KeycloakWebhookHandlerTest extends TestCase
{
    private RecordingDispatcher $dispatcher;
    private KeycloakWebhookHandler $handler;

    protected function setUp(): void
    {
        $this->dispatcher = new RecordingDispatcher();
        $this->handler = new KeycloakWebhookHandler(
            new WebhookRequestHandler(
                new WebhookSignatureVerifier(),
                [Envelopes::SECRET],
                new KeycloakEventHandler(new InMemoryCachePool(), new Psr14EventSink($this->dispatcher)),
            ),
            new Psr17Factory(),
            new Psr17Factory(),
        );
    }

    public function testDispatchesThenAcknowledgesTheDuplicate(): void
    {
        $body = Envelopes::body();

        self::assertJsonAnswer($this->post($body, Envelopes::signature($body)), 200, '{"status":"dispatched"}');
        self::assertJsonAnswer($this->post($body, Envelopes::signature($body)), 200, '{"status":"duplicate"}');
        self::assertCount(1, $this->dispatcher->events);
        self::assertInstanceOf(KeycloakEvent::class, $this->dispatcher->events[0]);
    }

    public function testRefusesAChangedBody(): void
    {
        $body = Envelopes::body();

        $response = $this->post(Envelopes::body('e-2'), Envelopes::signature($body));

        self::assertJsonAnswer($response, 401, '{"error":"signature_mismatch"}');
        self::assertSame([], $this->dispatcher->events);
    }

    public function testRefusesAMissingSignature(): void
    {
        self::assertJsonAnswer($this->post(Envelopes::body(), null), 401, '{"error":"signature_malformed"}');
    }

    public function testRefusesASignedBodyThatIsNotAnEnvelope(): void
    {
        $body = '{"hello":"world"}';

        self::assertJsonAnswer($this->post($body, Envelopes::signature($body)), 400, '{"error":"malformed_envelope"}');
    }

    public function testRefusesADeclaredLengthOverTheBoundWithoutReadingTheBody(): void
    {
        $body = new class implements StreamInterface {
            public bool $read = false;

            public function __toString(): string
            {
                $this->read = true;

                return '';
            }

            public function close(): void {}

            public function detach()
            {
                return null;
            }

            public function getSize(): ?int
            {
                return null;
            }

            public function tell(): int
            {
                return 0;
            }

            public function eof(): bool
            {
                return false;
            }

            public function isSeekable(): bool
            {
                return false;
            }

            public function seek(int $offset, int $whence = SEEK_SET): void {}

            public function rewind(): void {}

            public function isWritable(): bool
            {
                return false;
            }

            public function write(string $string): int
            {
                return 0;
            }

            public function isReadable(): bool
            {
                return true;
            }

            public function read(int $length): string
            {
                $this->read = true;

                return str_repeat('x', $length);
            }

            public function getContents(): string
            {
                $this->read = true;

                return '';
            }

            public function getMetadata(?string $key = null): mixed
            {
                return null;
            }
        };
        $request = new ServerRequest('POST', '/keycloak/events', ['Content-Length' => '70000'], $body);

        self::assertJsonAnswer($this->handler->handle($request), 413, '{"error":"too_large"}');
        self::assertFalse($body->read);
    }

    public function testReadsAnUndeclaredLongBodyOnlyUpToOneByteOverTheBound(): void
    {
        $stream = Stream::create(str_repeat('x', 200_000));
        $request = new ServerRequest('POST', '/keycloak/events', [], $stream);

        self::assertJsonAnswer($this->handler->handle($request), 413, '{"error":"too_large"}');
        self::assertSame(65_537, $stream->tell(), 'the rest of the body is never read');
    }

    public function testReadsTheBodyFromTheStartWhenItWasAlreadyRead(): void
    {
        $body = Envelopes::body();
        $stream = Stream::create($body);
        $stream->getContents();
        $request = new ServerRequest('POST', '/keycloak/events', [
            'X-Keycloak-Signature' => Envelopes::signature($body),
        ], $stream);

        self::assertJsonAnswer($this->handler->handle($request), 200, '{"status":"dispatched"}');
    }

    private function post(string $body, ?string $signature): ResponseInterface
    {
        $headers = ['Content-Length' => (string) strlen($body), 'X-Keycloak-Event-Id' => 'e-1'];
        if ($signature !== null) {
            $headers['X-Keycloak-Signature'] = $signature;
        }

        return $this->handler->handle(new ServerRequest('POST', '/keycloak/events', $headers, $body));
    }

    private static function assertJsonAnswer(ResponseInterface $response, int $status, string $body): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame($body, (string) $response->getBody());
    }
}
