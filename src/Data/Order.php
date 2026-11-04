<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Data;

/**
 * Order as returned by order_send/, order/{id}/ and orders/.
 *
 * Prices are in grosze, as returned by the API.
 */
final readonly class Order
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?int $serviceId,
        public ?string $serviceName,
        public ?string $waybillNumber,
        public ?string $trackingUrl,
        public ?string $status,
        public ?string $pickupNumber,
        public ?int $price,
        public ?int $priceGross,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && (string) $data[$key] !== '' ? (string) $data[$key] : null;
        $int = static fn(string $key): ?int => is_numeric($data[$key] ?? null) ? (int) $data[$key] : null;

        return new self(
            id: $int('id') ?? 0,
            serviceId: $int('service_id'),
            serviceName: $string('service_name'),
            waybillNumber: $string('waybill_number'),
            trackingUrl: $string('tracking_url'),
            status: $string('status'),
            pickupNumber: $string('pickup_number'),
            price: $int('price'),
            priceGross: $int('price_gross'),
            raw: $data,
        );
    }
}
