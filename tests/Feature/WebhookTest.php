<?php

declare(strict_types=1);

use Beziworld\Apaczka\Events\TrackingStatusChanged;
use Beziworld\Apaczka\Support\Signature;
use Beziworld\Apaczka\Tests\TestCase;
use Illuminate\Support\Facades\Event;

/**
 * @param array<array-key, mixed> $response
 */
function signedBody(array $response, ?string $secret = null): string
{
    $json = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS);
    $signature = hash_hmac('sha256', sprintf('%s::%s:', TestCase::APP_ID, $json), $secret ?? TestCase::APP_SECRET);

    return (string) json_encode(['signature' => $signature, 'response' => $response]);
}

function notificationPayload(): array
{
    return [
        'orderNumber' => '123456789',
        'statuses' => [
            ['status' => 'ON_THE_WAY', 'updatedAt' => '2026-11-04T08:45:00', 'trackingOperatorStatuses' => [['status' => 'IT', 'description' => 'W drodze / Łódź', 'place' => 'Łódź', 'updatedAt' => '2026-11-04T08:45:00']]],
            ['status' => 'OUT_FOR_DELIVERY', 'updatedAt' => '2026-11-04T10:15:00'],
        ],
    ];
}

it('accepts a signed notification and dispatches the event', function (): void {
    Event::fake([TrackingStatusChanged::class]);

    $this->call('POST', '/apaczka/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], signedBody(notificationPayload()))
        ->assertOk();

    Event::assertDispatched(TrackingStatusChanged::class, function (TrackingStatusChanged $event): bool {
        $latest = $event->notification->latest();

        return $event->notification->orderId === '123456789'
            && count($event->notification->statuses) === 2
            && $latest?->status === 'OUT_FOR_DELIVERY'
            && $latest->occurredAt?->toIso8601String() === '2026-11-04T10:15:00+01:00';
    });
});

it('acknowledges notifications without statuses', function (): void {
    Event::fake([TrackingStatusChanged::class]);

    $this->call('POST', '/apaczka/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], signedBody(['orderNumber' => 5, 'statuses' => []]))
        ->assertOk();

    Event::assertDispatched(TrackingStatusChanged::class, fn(TrackingStatusChanged $event): bool => $event->notification->latest() === null && $event->notification->orderId === '5');
});

it('rejects forged, tampered and malformed notifications', function (string $body): void {
    Event::fake([TrackingStatusChanged::class]);

    $this->call('POST', '/apaczka/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertStatus(400);

    Event::assertNotDispatched(TrackingStatusChanged::class);
})->with([
    'wrong secret' => fn() => signedBody(notificationPayload(), 'other'),
    'tampered' => fn() => str_replace('123456789', '987654321', signedBody(notificationPayload())),
    'no signature' => fn() => (string) json_encode(['response' => notificationPayload()]),
    'no response' => fn() => (string) json_encode(['signature' => 'abc']),
    'not json' => fn() => 'signature=abc',
]);

it('matches the signature scheme of the official SDK', function (): void {
    $response = ['orderNumber' => '1', 'statuses' => [['status' => 'DELIVERED', 'updatedAt' => '2026-11-04T10:00:00', 'note' => 'Zażółć https://x.pl/a']]];

    expect(Signature::forWebhook('app', 'secret', $response))
        ->toBe(hash_hmac('sha256', 'app::{"orderNumber":"1","statuses":[{"status":"DELIVERED","updatedAt":"2026-11-04T10:00:00","note":"Zażółć https://x.pl/a"}]}:', 'secret'))
        ->and(Signature::forRequest('app', 'secret', 'order_send/', '{}', 1752994800))
        ->toBe(hash_hmac('sha256', 'app:order_send/:{}:1752994800', 'secret'));
});

it('registers the named webhook route', function (): void {
    expect(app('router')->has('apaczka.webhook'))->toBeTrue();
});
