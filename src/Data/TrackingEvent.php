<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Data;

use Carbon\CarbonImmutable;

/**
 * One tracking event: a normalised status plus the carrier's original status.
 *
 * Polling statuses: NEW, PICKUP, IN_TRANSIT, DELIVERED, DELIVERED_NO_SYSTEM,
 * EXCEPTION, RETURNED_TO_SHIPPER, CANCELLED, CORRECTION, UNKNOWN. Webhook
 * statuses use a different vocabulary (e.g. ON_THE_WAY, CANCELED).
 */
final readonly class TrackingEvent
{
    public function __construct(
        public string $status,
        public ?string $originalStatus,
        public ?string $description,
        public ?string $place,
        public ?CarbonImmutable $occurredAt,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data, string $timezone = 'UTC'): self
    {
        $string = static fn(string ...$keys): ?string => array_reduce(
            $keys,
            static fn(?string $found, string $key): ?string => $found ?? (is_scalar($data[$key] ?? null) && (string) $data[$key] !== '' ? (string) $data[$key] : null),
        );
        $date = $string('updated_at', 'updatedAt');

        return new self(
            status: $string('status') ?? 'UNKNOWN',
            originalStatus: $string('status_original'),
            description: $string('description'),
            place: $string('place'),
            occurredAt: $date !== null ? CarbonImmutable::parse($date, $timezone) : null,
        );
    }

    public function isDelivered(): bool
    {
        return in_array($this->status, ['DELIVERED', 'DELIVERED_NO_SYSTEM', 'WAITING_FOR_PAYOUT', 'SENT'], true);
    }
}
