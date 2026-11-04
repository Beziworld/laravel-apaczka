<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Support;

/**
 * HMAC-SHA256 signatures of Apaczka API v2.
 */
final class Signature
{
    /**
     * Flags the platform uses when it serialises the signed webhook payload.
     */
    public const int WEBHOOK_JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS;

    /**
     * Signature of an API request: HMAC over "app_id:route:request:expires".
     *
     * The route includes path parameters and the trailing slash, and the
     * request is the exact JSON string sent in the form field.
     */
    public static function forRequest(string $appId, #[\SensitiveParameter] string $appSecret, string $route, string $request, int $expires): string
    {
        return hash_hmac('sha256', sprintf('%s:%s:%s:%s', $appId, $route, $request, $expires), $appSecret);
    }

    /**
     * Signature of a push tracking notification: HMAC over "app_id::json:".
     *
     * @param array<array-key, mixed> $response The decoded "response" object of the notification.
     */
    public static function forWebhook(string $appId, #[\SensitiveParameter] string $appSecret, array $response): string
    {
        return hash_hmac('sha256', sprintf('%s::%s:', $appId, (string) json_encode($response, self::WEBHOOK_JSON_FLAGS)), $appSecret);
    }
}
