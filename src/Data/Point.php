<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Data;

/**
 * Parcel point (locker, pickup point) of a carrier.
 *
 * Pass $id as Address::$pointId to deliver to or send from the point.
 */
final readonly class Point
{
    /**
     * @param array<array-key, mixed> $openingHours
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $id,
        public ?string $type,
        public ?string $subtype,
        public ?string $name,
        public ?string $street,
        public ?string $postalCode,
        public ?string $city,
        public ?string $countryCode,
        public ?float $latitude,
        public ?float $longitude,
        public bool $cod,
        public bool $send,
        public bool $deliver,
        public array $openingHours = [],
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $address = is_array($data['address'] ?? null) ? $data['address'] : [];
        $string = static fn(array $source, string $key): ?string => is_scalar($source[$key] ?? null) && (string) $source[$key] !== '' ? (string) $source[$key] : null;
        $street = trim(implode(' ', array_filter([$string($address, 'street'), $string($address, 'house_number')], static fn(?string $part): bool => $part !== null)));
        $flat = $string($address, 'flat_number');

        return new self(
            id: $string($data, 'foreign_address_id') ?? '',
            type: $string($data, 'type'),
            subtype: $string($data, 'subtype'),
            name: $string($data, 'name'),
            street: $street !== '' ? $street . ($flat !== null ? '/' . $flat : '') : $string($address, 'line1'),
            postalCode: $string($address, 'postal_code'),
            city: $string($address, 'city'),
            countryCode: $string($address, 'country_code'),
            latitude: is_numeric($address['latitude'] ?? null) ? (float) $address['latitude'] : null,
            longitude: is_numeric($address['longitude'] ?? null) ? (float) $address['longitude'] : null,
            cod: (bool) ($data['option_cod'] ?? false),
            send: (bool) ($data['option_send'] ?? false),
            deliver: (bool) ($data['option_deliver'] ?? false),
            openingHours: is_array($data['open_hours'] ?? null) ? $data['open_hours'] : [],
            raw: $data,
        );
    }
}
