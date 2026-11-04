<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Data;

/**
 * Sender or receiver address.
 *
 * For parcel point delivery (or drop-off) set $pointId to the point
 * identifier returned by ApaczkaClient::points() (foreign_address_id).
 */
final readonly class Address
{
    public function __construct(
        public string $name,
        public string $line1,
        public string $postalCode,
        public string $city,
        public string $countryCode = 'PL',
        public ?string $line2 = null,
        public ?string $contactPerson = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?bool $isResidential = null,
        public ?string $pointId = null,
        public ?string $pointSubtype = null,
        public ?string $stateCode = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn(string $key): ?string => is_scalar($data[$key] ?? null) && (string) $data[$key] !== '' ? (string) $data[$key] : null;

        return new self(
            name: $string('name') ?? '',
            line1: $string('line1') ?? '',
            postalCode: $string('postal_code') ?? '',
            city: $string('city') ?? '',
            countryCode: $string('country_code') ?? 'PL',
            line2: $string('line2'),
            contactPerson: $string('contact_person'),
            email: $string('email'),
            phone: $string('phone'),
            isResidential: isset($data['is_residential']) ? (bool) $data['is_residential'] : null,
            pointId: $string('foreign_address_id'),
            pointSubtype: $string('foreign_address_subtype'),
            stateCode: $string('state_code'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'postal_code' => $this->postalCode,
            'city' => $this->city,
            'country_code' => strtoupper($this->countryCode),
            'state_code' => $this->stateCode,
            'contact_person' => $this->contactPerson,
            'email' => $this->email,
            'phone' => $this->phone,
            'is_residential' => $this->isResidential === null ? null : (int) $this->isResidential,
            'foreign_address_id' => $this->pointId,
            'foreign_address_subtype' => $this->pointSubtype,
        ], static fn(mixed $value): bool => $value !== null);
    }
}
