<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Testing;

use Beziworld\Apaczka\ApaczkaConfig;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the Apaczka client.
 *
 * It works at the HTTP layer: it registers canned response envelopes,
 * chosen by the API method route, on the application's HTTP client factory
 * for the sandbox and production endpoints, so the real client, its request
 * signing and its data objects run unchanged while no request leaves the
 * test. Assertions inspect only the requests sent to Apaczka.
 */
final class ApaczkaFake
{
    public const int ORDER_ID = 123456;

    public const string WAYBILL = '6800000000000';

    private const array ENDPOINTS = [ApaczkaConfig::SANDBOX_URL, ApaczkaConfig::PRODUCTION_URL];

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, mixed> $responses Overrides keyed by a route pattern such as "tracking/*". An array is the
     *        "response" part of a successful envelope; a PromiseInterface or Closure(Request) is used as it is.
     *        Overrides are matched before the defaults.
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];

        foreach ($responses + self::defaults() as $route => $response) {
            foreach (self::ENDPOINTS as $endpoint) {
                $stubs[$endpoint . ltrim($route, '/')] = is_array($response) ? self::envelope($response) : $response;
            }
        }

        /** @var array<string, PromiseInterface|callable> $stubs */
        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one Apaczka request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching Apaczka request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected Apaczka request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d Apaczka requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that an order was sent, optionally matching the decoded "order" payload.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertShipmentCreated(?Closure $callback = null): void
    {
        $this->assertSent(static function (Request $request) use ($callback): bool {
            if (self::route($request) !== 'order_send/') {
                return false;
            }

            $order = self::payload($request)['order'] ?? null;

            return $callback === null || (is_array($order) && $callback($order));
        });
    }

    /**
     * Asserts that a waybill (label) was downloaded, optionally for the given order id.
     */
    public function assertLabelRequested(?int $orderId = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $orderId === null
            ? str_starts_with(self::route($request), 'waybill/')
            : self::route($request) === 'waybill/' . $orderId . '/');
    }

    /**
     * Asserts that a courier pickup was ordered, for one order or in a batch.
     */
    public function assertPickupOrdered(): void
    {
        $this->assertSent(static fn(Request $request): bool => str_starts_with(self::route($request), 'pickup/')
            || self::route($request) === 'batch_pickup/');
    }

    /**
     * Requests sent to Apaczka, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => self::route($request) !== '' && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * @return array<string, array<array-key, mixed>|PromiseInterface>
     */
    private static function defaults(): array
    {
        $order = [
            'id' => self::ORDER_ID,
            'service_id' => 41,
            'waybill_number' => self::WAYBILL,
            'tracking_url' => 'https://www.apaczka.pl/sledz-przesylke/?waybill_number=' . self::WAYBILL,
            'status' => 'NEW',
            'price' => 1200,
            'price_gross' => 1476,
        ];

        return [
            'service_structure/' => ['services' => [['service_id' => 41, 'name' => 'InPost Paczkomaty']], 'options' => [], 'package_type' => []],
            'order_valuation/' => ['price_table' => ['41' => ['price' => 1200, 'price_gross' => 1476]]],
            'order_send/' => ['order' => $order],
            'order/*' => ['order' => $order],
            'orders/' => ['orders' => [$order]],
            'cancel_order/*' => [],
            'waybill/*' => ['waybill' => base64_encode("%PDF-1.4\n% fake Apaczka waybill\n"), 'type' => 'pdf'],
            'turn_in/' => ['turn_in' => base64_encode("%PDF-1.4\n% fake Apaczka protocol\n")],
            'dispatch_code/*' => ['dispatch_code' => '123456'],
            'pickup_hours/' => ['hours' => [['date' => '2026-11-05', 'hours' => ['09:00-16:00']]]],
            'pickup/*' => ['pickup_number' => 'P1'],
            'batch_pickup/' => ['pickup_number' => 'P1'],
            'points/*' => ['points' => ['KRA01M' => [
                'foreign_address_id' => 'KRA01M',
                'type' => 'INPOST',
                'subtype' => 'parcel_locker',
                'name' => 'KRA01M',
                'address' => ['street' => 'Długa', 'house_number' => '5', 'postal_code' => '30-001', 'city' => 'Kraków', 'country_code' => 'PL', 'latitude' => '50.06', 'longitude' => '19.94'],
                'option_cod' => 1,
                'option_send' => 1,
                'option_deliver' => 1,
            ]]],
            'tracking/*' => ['service' => 'InPost Paczkomaty', 'data' => [
                ['status' => 'DELIVERED', 'status_original' => 'Doręczona', 'description' => 'Paczka odebrana', 'place' => 'Kraków', 'updated_at' => '2026-11-05T12:00:00+00:00'],
                ['status' => 'IN_TRANSIT', 'updated_at' => '2026-11-04T08:00:00+00:00'],
            ]],
            '*' => self::envelope(null, 400, 'No fake response for this method'),
        ];
    }

    /**
     * @param array<array-key, mixed>|null $response
     */
    private static function envelope(?array $response, int $status = 200, string $message = ''): PromiseInterface
    {
        return HttpFactory::response(['status' => $status, 'message' => $message, 'response' => $response]);
    }

    /**
     * API method route of an Apaczka request, or an empty string for other services.
     */
    private static function route(Request $request): string
    {
        foreach (self::ENDPOINTS as $endpoint) {
            if (str_starts_with($request->url(), $endpoint)) {
                return substr($request->url(), strlen($endpoint));
            }
        }

        return '';
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function payload(Request $request): array
    {
        $payload = is_string($request['request'] ?? null) ? json_decode($request['request'], true) : null;

        return is_array($payload) ? $payload : [];
    }
}
