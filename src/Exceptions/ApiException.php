<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Exceptions;

use Throwable;

/**
 * Raised when Apaczka rejects a request or cannot be reached.
 *
 * Apaczka answers every call with HTTP 200; the real outcome is the
 * "status" field of the response envelope, exposed by apiStatus().
 */
final class ApiException extends ApaczkaException
{
    public function __construct(
        string $message,
        private readonly ?int $apiStatus = null,
        private readonly ?string $route = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $apiStatus ?? 0, $previous);
    }

    public static function fromEnvelope(string $route, int $status, ?string $message): self
    {
        return new self(
            sprintf('Apaczka %s failed (%d): %s', $route, $status, $message !== null && $message !== '' ? $message : 'unknown error'),
            $status,
            $route,
        );
    }

    public static function http(string $route, int $httpStatus): self
    {
        return new self(sprintf('Apaczka %s failed with HTTP status %d.', $route, $httpStatus), $httpStatus, $route);
    }

    public static function transport(string $route, Throwable $previous): self
    {
        return new self('Could not connect to Apaczka: ' . $previous->getMessage(), route: $route, previous: $previous);
    }

    public function apiStatus(): ?int
    {
        return $this->apiStatus;
    }

    public function route(): ?string
    {
        return $this->route;
    }

    public function isSignatureError(): bool
    {
        return str_contains(strtolower($this->getMessage()), 'signature');
    }
}
