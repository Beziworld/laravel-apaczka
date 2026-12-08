<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Facades;

use Beziworld\Apaczka\ApaczkaClient;
use Beziworld\Apaczka\Testing\ApaczkaFake;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * @method static array<array-key, mixed> serviceStructure()
 * @method static array<int, array{price: int, price_gross: int}> valuation(\Beziworld\Apaczka\Data\OrderRequest|array<string, mixed> $order)
 * @method static \Beziworld\Apaczka\Data\Order sendOrder(\Beziworld\Apaczka\Data\OrderRequest|array<string, mixed> $order)
 * @method static \Beziworld\Apaczka\Data\Order order(int $id)
 * @method static list<\Beziworld\Apaczka\Data\Order> orders(int $page = 1, int $limit = 25)
 * @method static void cancelOrder(int $id)
 * @method static string waybill(int $orderId)
 * @method static string turnIn(list<int> $orderIds)
 * @method static array<array-key, mixed> dispatchCode(int $orderId)
 * @method static array<array-key, mixed> pickupHours(string $postalCode, ?int $serviceId = null)
 * @method static array<array-key, mixed> pickup(int $orderId, \DateTimeInterface|string $date, string $from, string $to)
 * @method static array<array-key, mixed> batchPickup(list<int> $orderIds, \DateTimeInterface|string $date, string $from, string $to)
 * @method static list<\Beziworld\Apaczka\Data\Point> points(string $type, string $countryCode = 'PL', ?string $subtype = null)
 * @method static \Beziworld\Apaczka\Data\Tracking tracking(string $waybillNumber)
 * @method static array<array-key, mixed> call(string $route, array<string, mixed> $payload = [])
 * @method static \Beziworld\Apaczka\ApaczkaConfig config()
 *
 * @see ApaczkaClient
 */
final class Apaczka extends Facade
{
    /**
     * Replaces Apaczka HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by an API path pattern, see ApaczkaFake::fake().
     */
    public static function fake(array $responses = []): ApaczkaFake
    {
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertShipmentCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertShipmentCreated($callback);
    }

    public static function assertLabelRequested(?int $orderId = null): void
    {
        self::testDouble()->assertLabelRequested($orderId);
    }

    public static function assertPickupOrdered(): void
    {
        self::testDouble()->assertPickupOrdered();
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     * @return \Illuminate\Support\Collection<int, \Illuminate\Http\Client\Request>
     */
    public static function recorded(?Closure $callback = null): \Illuminate\Support\Collection
    {
        return self::testDouble()->recorded($callback);
    }

    protected static function getFacadeAccessor(): string
    {
        return ApaczkaClient::class;
    }

    private static function testDouble(): ApaczkaFake
    {
        return new ApaczkaFake(static::getFacadeApplication()?->make(HttpFactory::class) ?? new HttpFactory());
    }
}
