<?php

declare(strict_types=1);

namespace Apacheborys\KeycloakPsr15;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * @internal
 */
final class JsonResponse
{
    /**
     * @param array<string, string> $body
     */
    public static function create(
        ResponseFactoryInterface $responseFactory,
        StreamFactoryInterface $streamFactory,
        int $status,
        array $body,
    ): ResponseInterface {
        return $responseFactory->createResponse($status)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($streamFactory->createStream(
                json_encode($body, JSON_THROW_ON_ERROR),
            ));
    }
}
