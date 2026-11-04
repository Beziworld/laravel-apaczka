<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Data;

/**
 * One parcel of an order: dimensions in centimetres, weight in kilograms.
 */
final readonly class Parcel
{
    public const string TYPE_PARCEL = 'PACZKA';

    public const string TYPE_PALLET = 'PALETA';

    public const string TYPE_ENVELOPE = 'KOPERTA';

    public function __construct(
        public float $length,
        public float $width,
        public float $height,
        public float $weight,
        public string $type = self::TYPE_PARCEL,
        public bool $nonStandard = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'shipment_type_code' => $this->type,
            'dimension1' => $this->length,
            'dimension2' => $this->width,
            'dimension3' => $this->height,
            'weight' => $this->weight,
            'is_nstd' => (int) $this->nonStandard,
        ];
    }
}
