<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Http\Controllers;

use Beziworld\Apaczka\ApaczkaConfig;
use Beziworld\Apaczka\Data\Notification;
use Beziworld\Apaczka\Events\TrackingStatusChanged;
use Beziworld\Apaczka\Exceptions\InvalidWebhook;
use Beziworld\Apaczka\Support\Signature;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use JsonException;
use Psr\Log\LoggerInterface;

/**
 * Receives Apaczka push tracking notifications.
 *
 * The body is decoded from the raw request content and the signature is
 * checked against the "response" object re-encoded the way the platform
 * signs it. Authentic notifications are acknowledged with HTTP 200, which
 * stops redelivery; rejected ones receive HTTP 400.
 */
final class WebhookController
{
    public function __construct(
        private readonly ApaczkaConfig $config,
        private readonly Dispatcher $events,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(Request $request): Response
    {
        try {
            $notification = $this->verify($request->getContent());
        } catch (InvalidWebhook $exception) {
            $this->logger->warning('Rejected Apaczka webhook: ' . $exception->getMessage(), ['ip' => $request->ip()]);

            return new Response('', 400);
        }

        $this->events->dispatch(new TrackingStatusChanged($notification));

        return new Response('', 200);
    }

    /**
     * @throws InvalidWebhook
     */
    private function verify(string $body): Notification
    {
        try {
            $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidWebhook::malformed('the body is not valid JSON');
        }

        if (! is_array($payload) || ! is_array($payload['response'] ?? null)) {
            throw InvalidWebhook::malformed('the response object is missing');
        }

        $signature = $payload['signature'] ?? null;

        if (! is_string($signature) || ! hash_equals(Signature::forWebhook($this->config->appId, $this->config->appSecret, $payload['response']), strtolower($signature))) {
            throw InvalidWebhook::invalidSignature();
        }

        return Notification::fromArray($payload['response']);
    }
}
