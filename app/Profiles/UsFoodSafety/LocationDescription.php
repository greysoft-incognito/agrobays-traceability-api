<?php

namespace App\Profiles\UsFoodSafety;

use App\Trace\Assurance\LineageSnapshot;

/**
 * A location description as 21 CFR 1.1310 defines it: business name, phone number and physical
 * address (or, for a farm, its geographic coordinates). Built from site and origin facts.
 */
final class LocationDescription
{
    public const ADDRESS = 'fsma.location_address';

    public const PHONE = 'fsma.location_phone';

    public const BUSINESS = 'fsma.business_name';

    /**
     * @param  array<int, string>  $missing
     */
    public function __construct(
        public readonly ?string $name,
        public readonly ?string $address,
        public readonly ?string $phone,
        public readonly array $missing,
    ) {}

    public static function ofSite(LineageSnapshot $snapshot, ?string $code): self
    {
        $site = $snapshot->site($code);

        if (! $site) {
            return new self(null, null, null, [__('location')]);
        }

        $name = self::fact($snapshot, 'site', $code, self::BUSINESS) ?? $site['name'];
        $address = self::fact($snapshot, 'site', $code, self::ADDRESS);
        $phone = self::fact($snapshot, 'site', $code, self::PHONE);

        return new self($name, $address, $phone, self::gaps($address, $phone));
    }

    public static function ofOrigin(LineageSnapshot $snapshot, ?string $code): self
    {
        $origin = $snapshot->origin($code);

        if (! $origin) {
            return new self(null, null, null, [__('farm')]);
        }

        $actor = $snapshot->actorOf($origin);
        $coordinates = $origin['latitude'] !== null ? sprintf('%.6f, %.6f', $origin['latitude'], $origin['longitude']) : null;
        $address = self::fact($snapshot, 'origin', $code, self::ADDRESS) ?? $coordinates;
        $phone = self::fact($snapshot, 'origin', $code, self::PHONE);

        return new self($actor['name'] ?? $origin['name'], $address, $phone, self::gaps($address, $phone));
    }

    public function line(): ?string
    {
        $line = collect([$this->name, $this->address, $this->phone])->filter()->implode(' · ');

        return $line !== '' ? $line : null;
    }

    protected static function fact(LineageSnapshot $snapshot, string $subject, string $code, string $key): ?string
    {
        $value = $snapshot->fact($subject, $code, $key)['value'] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    protected static function gaps(?string $address, ?string $phone): array
    {
        return array_values(array_filter([$address ? null : __('address'), $phone ? null : __('phone number')]));
    }
}
