<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Data;

/**
 * Tracking history of a waybill, newest event first.
 */
final readonly class Tracking
{
    /**
     * @param list<TrackingEvent> $events
     */
    public function __construct(
        public ?string $service,
        public array $events,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $events = [];

        foreach (is_array($data['data'] ?? null) ? $data['data'] : [] as $event) {
            if (is_array($event)) {
                $events[] = TrackingEvent::fromArray($event);
            }
        }

        return new self(is_scalar($data['service'] ?? null) ? (string) $data['service'] : null, $events);
    }

    public function latest(): ?TrackingEvent
    {
        return $this->events[0] ?? null;
    }

    public function isDelivered(): bool
    {
        return $this->latest()?->isDelivered() ?? false;
    }
}
