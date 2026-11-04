<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Facades;

use Beziworld\Apaczka\ApaczkaClient;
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
    protected static function getFacadeAccessor(): string
    {
        return ApaczkaClient::class;
    }
}
