<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Data;

/**
 * Authentic push tracking notification.
 *
 * $orderId is the Apaczka order id returned by order_send/, not the
 * waybill number. Timestamps are Europe/Warsaw local time.
 */
final readonly class Notification
{
    /**
     * @param list<TrackingEvent> $statuses
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $orderId,
        public array $statuses,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $response
     */
    public static function fromArray(array $response): self
    {
        $statuses = [];

        foreach (is_array($response['statuses'] ?? null) ? $response['statuses'] : [] as $status) {
            if (is_array($status)) {
                $statuses[] = TrackingEvent::fromArray($status, 'Europe/Warsaw');
            }
        }

        return new self(is_scalar($response['orderNumber'] ?? null) ? (string) $response['orderNumber'] : '', $statuses, $response);
    }

    /**
     * Most recent status of the notification, or null when it carries none.
     */
    public function latest(): ?TrackingEvent
    {
        $latest = null;

        foreach ($this->statuses as $status) {
            if ($latest === null || ($status->occurredAt !== null && $latest->occurredAt !== null && $status->occurredAt->greaterThan($latest->occurredAt))) {
                $latest = $status;
            }
        }

        return $latest;
    }
}
