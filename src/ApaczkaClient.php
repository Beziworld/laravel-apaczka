<?php

declare(strict_types=1);

namespace Beziworld\Apaczka;

use Beziworld\Apaczka\Data\Order;
use Beziworld\Apaczka\Data\OrderRequest;
use Beziworld\Apaczka\Data\Point;
use Beziworld\Apaczka\Data\Tracking;
use Beziworld\Apaczka\Exceptions\ApaczkaException;
use Beziworld\Apaczka\Exceptions\ApiException;
use Beziworld\Apaczka\Support\HttpLogger;
use Beziworld\Apaczka\Support\Signature;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * Apaczka.pl API v2 client.
 *
 * Every call is a signed form POST; the real outcome is the "status" field
 * of the response envelope, because the API always answers with HTTP 200.
 *
 * Connection errors, HTTP 429 and 5xx responses are retried only for the
 * read-only methods listed in RETRYABLE_ROUTES. Methods that create or
 * change something (order_send/, cancel_order/, pickup/, batch_pickup/,
 * turn_in/) are sent exactly once, because they are not idempotent.
 */
final class ApaczkaClient
{
    /**
     * Route prefixes of read-only methods that are safe to repeat after a transient failure.
     */
    public const array RETRYABLE_ROUTES = [
        'service_structure/',
        'order_valuation/',
        'order/',
        'orders/',
        'waybill/',
        'dispatch_code/',
        'pickup_hours/',
        'points/',
        'tracking/',
    ];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly ApaczkaConfig $config,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function config(): ApaczkaConfig
    {
        return $this->config;
    }

    /**
     * Services, parcel types, options and pickup types available to the account.
     *
     * @return array<array-key, mixed>
     */
    public function serviceStructure(): array
    {
        return $this->call('service_structure/');
    }

    /**
     * Prices of the order, keyed by service id: ['price' => net, 'price_gross' => gross], in grosze.
     *
     * Without a service id the API quotes every eligible service.
     *
     * @param OrderRequest|array<string, mixed> $order
     * @return array<int, array{price: int, price_gross: int}>
     */
    public function valuation(OrderRequest|array $order): array
    {
        $data = $this->call('order_valuation/', ['order' => $order instanceof OrderRequest ? $order->toArray() : $order]);
        $prices = [];

        foreach (is_array($data['price_table'] ?? null) ? $data['price_table'] : [] as $serviceId => $price) {
            if (is_array($price)) {
                $prices[(int) $serviceId] = [
                    'price' => is_numeric($price['price'] ?? null) ? (int) $price['price'] : 0,
                    'price_gross' => is_numeric($price['price_gross'] ?? null) ? (int) $price['price_gross'] : 0,
                ];
            }
        }

        return $prices;
    }

    /**
     * Creates an order; the response carries the order id and waybill number.
     *
     * @param OrderRequest|array<string, mixed> $order
     */
    public function sendOrder(OrderRequest|array $order): Order
    {
        $data = $this->call('order_send/', ['order' => $order instanceof OrderRequest ? $order->toArray() : $order]);

        return Order::fromArray(is_array($data['order'] ?? null) ? $data['order'] : $data);
    }

    public function order(int $id): Order
    {
        $data = $this->call('order/' . $id . '/');

        return Order::fromArray(is_array($data['order'] ?? null) ? $data['order'] : $data);
    }

    /**
     * @return list<Order>
     */
    public function orders(int $page = 1, int $limit = 25): array
    {
        $data = $this->call('orders/', ['page' => max(1, $page), 'limit' => min(25, max(1, $limit))]);

        return array_values(array_map(Order::fromArray(...), array_filter(is_array($data['orders'] ?? null) ? $data['orders'] : [], is_array(...))));
    }

    public function cancelOrder(int $id): void
    {
        $this->call('cancel_order/' . $id . '/');
    }

    /**
     * Shipping label (waybill) of an order, as binary PDF.
     */
    public function waybill(int $orderId): string
    {
        return $this->document($this->call('waybill/' . $orderId . '/'), 'waybill');
    }

    /**
     * Handover protocol for the given orders, as binary PDF.
     *
     * @param list<int> $orderIds
     */
    public function turnIn(array $orderIds): string
    {
        return $this->document($this->call('turn_in/', ['order_ids' => $orderIds]), 'turn_in');
    }

    /**
     * Drop-off code (for example an InPost locker code) of an order.
     *
     * @return array<array-key, mixed>
     */
    public function dispatchCode(int $orderId): array
    {
        return $this->call('dispatch_code/' . $orderId . '/');
    }

    /**
     * Available courier pickup windows for a postal code.
     *
     * @return array<array-key, mixed>
     */
    public function pickupHours(string $postalCode, ?int $serviceId = null): array
    {
        return $this->call('pickup_hours/', array_filter(['postal_code' => $postalCode, 'service_id' => $serviceId], static fn(mixed $value): bool => $value !== null));
    }

    /**
     * Orders a courier pickup for an existing order.
     *
     * @return array<array-key, mixed>
     */
    public function pickup(int $orderId, DateTimeInterface|string $date, string $from, string $to): array
    {
        return $this->call('pickup/' . $orderId . '/', ['date' => CarbonImmutable::parse($date)->format('Y-m-d'), 'hour_from' => $from, 'hour_to' => $to]);
    }

    /**
     * Orders one courier pickup for several orders.
     *
     * @param list<int> $orderIds
     * @return array<array-key, mixed>
     */
    public function batchPickup(array $orderIds, DateTimeInterface|string $date, string $from, string $to): array
    {
        return $this->call('batch_pickup/', [
            'order_ids' => $orderIds,
            'date' => CarbonImmutable::parse($date)->format('Y-m-d'),
            'hour_from' => $from,
            'hour_to' => $to,
        ]);
    }

    /**
     * Parcel points of a carrier, for example "INPOST", "DPD", "POCZTA", "ORLEN" or "UPS".
     *
     * @return list<Point>
     */
    public function points(string $type, string $countryCode = 'PL', ?string $subtype = null): array
    {
        $data = $this->call('points/' . rawurlencode(strtoupper($type)) . '/', array_filter(['country_code' => $countryCode, 'subtype' => $subtype], static fn(mixed $value): bool => $value !== null));

        return array_values(array_map(Point::fromArray(...), array_filter(is_array($data['points'] ?? null) ? $data['points'] : [], is_array(...))));
    }

    /**
     * Tracking history of a carrier waybill number.
     */
    public function tracking(string $waybillNumber): Tracking
    {
        return Tracking::fromArray($this->call('tracking/' . rawurlencode($waybillNumber) . '/'));
    }

    /**
     * Calls any API v2 method and returns the "response" part of the envelope.
     *
     * @param string $route Method path with path parameters and the trailing slash, e.g. "order/123/".
     * @param array<string, mixed> $payload
     * @return array<array-key, mixed>
     *
     * @throws ApiException
     */
    public function call(string $route, array $payload = []): array
    {
        $route = ltrim($route, '/');
        $request = json_encode($payload === [] ? new \stdClass() : $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $expires = CarbonImmutable::now()->addMinutes(10)->getTimestamp();

        $pending = $this->http->createPendingRequest()
            ->asForm()
            ->acceptJson()
            ->timeout($this->config->timeout)
            ->withUserAgent('beziworld/laravel-apaczka');

        if ($this->logger !== null) {
            $pending->withMiddleware(HttpLogger::middleware($this->logger, 'Apaczka'));
        }

        if (self::isRetryable($route)) {
            $pending = $this->config->retryPolicy()->apply($pending);
        }

        try {
            $response = $pending->post($this->config->baseUrl() . $route, [
                'app_id' => $this->config->appId,
                'request' => $request,
                'expires' => $expires,
                'signature' => Signature::forRequest($this->config->appId, $this->config->appSecret, $route, $request, $expires),
            ]);
        } catch (ConnectionException $exception) {
            throw ApiException::transport($route, $exception);
        }

        $body = $response->json();

        if (! is_array($body) || ! isset($body['status'])) {
            throw ApiException::http($route, $response->status());
        }

        $status = is_numeric($body['status']) ? (int) $body['status'] : 0;

        if ($status !== 200) {
            throw ApiException::fromEnvelope($route, $status, is_scalar($body['message'] ?? null) ? (string) $body['message'] : null);
        }

        return is_array($body['response'] ?? null) ? $body['response'] : [];
    }

    /**
     * Whether the route is a read-only method; the signature stays valid for ten minutes, so a retry reuses it.
     */
    private static function isRetryable(string $route): bool
    {
        foreach (self::RETRYABLE_ROUTES as $prefix) {
            if (str_starts_with($route, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function document(array $data, string $key): string
    {
        $encoded = is_string($data[$key] ?? null) ? base64_decode($data[$key], true) : false;

        return $encoded !== false && $encoded !== '' ? $encoded : throw new ApaczkaException(sprintf('Apaczka returned no %s document.', $key));
    }
}
