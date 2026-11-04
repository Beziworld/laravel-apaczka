<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Exceptions;

/**
 * Raised when a push tracking notification is malformed or its signature does not match.
 */
final class InvalidWebhook extends ApaczkaException
{
    public static function malformed(string $reason): self
    {
        return new self('Malformed Apaczka webhook: ' . $reason);
    }

    public static function invalidSignature(): self
    {
        return new self('The Apaczka webhook signature does not match.');
    }
}
