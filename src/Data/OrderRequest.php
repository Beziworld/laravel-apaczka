<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Data;

use DateTimeInterface;

/**
 * Order sent to order_send/ or priced with order_valuation/.
 *
 * Money is given in zloty and converted to grosze, the unit of the API.
 * Without $pickupDate the parcels are dropped off by the sender (SELF);
 * with it a courier collects them in the given window.
 */
final readonly class OrderRequest
{
    /**
     * @param list<Parcel> $parcels
     * @param array<int|string, int> $options Option identifiers from service_structure/, e.g. [58 => 1].
     */
    public function __construct(
        public ?int $serviceId,
        public Address $sender,
        public Address $receiver,
        public array $parcels,
        public string $content = '',
        public ?string $comment = null,
        public ?float $codAmount = null,
        public ?string $codBankAccount = null,
        public ?float $declaredValue = null,
        public ?DateTimeInterface $pickupDate = null,
        public string $pickupFrom = '09:00',
        public string $pickupTo = '16:00',
        public array $options = [],
        public ?string $pushTrackingUrl = null,
        public bool $zebraLabel = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $order = [
            'service_id' => $this->serviceId,
            'address' => ['sender' => $this->sender->toArray(), 'receiver' => $this->receiver->toArray()],
            'shipment' => array_map(static fn(Parcel $parcel): array => $parcel->toArray(), $this->parcels),
            'pickup' => $this->pickupDate !== null
                ? ['type' => 'COURIER', 'date' => $this->pickupDate->format('Y-m-d'), 'hours_from' => $this->pickupFrom, 'hours_to' => $this->pickupTo]
                : ['type' => 'SELF'],
            'content' => $this->content,
            'comment' => $this->comment,
            'shipment_value' => $this->declaredValue !== null ? self::grosze($this->declaredValue) : null,
            'cod' => $this->codAmount !== null
                ? array_filter(['amount' => self::grosze($this->codAmount), 'currency' => 'PLN', 'bankaccount' => $this->codBankAccount], static fn(mixed $value): bool => $value !== null)
                : null,
            'option' => $this->options !== [] ? $this->options : null,
            'push_tracking_url' => $this->pushTrackingUrl,
            'is_zebra' => $this->zebraLabel ? 1 : null,
        ];

        return array_filter($order, static fn(mixed $value): bool => $value !== null);
    }

    private static function grosze(float $amount): int
    {
        return (int) round($amount * 100);
    }
}
