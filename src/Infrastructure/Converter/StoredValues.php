<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Converter;

use ArchIM\Validity;

/**
 * The stored shape of the values inside Product attribution's private events, shared by the hand-written event
 * converters and the read models. Dates are ISO 8601 with microseconds; an open start or end of a validity is null, as
 * in public events.
 *
 * @internal
 */
final class StoredValues
{
    public const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->format(self::DATE_FORMAT);
    }

    public static function toDate(string $date): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $date) ?: throw new \InvalidArgumentException('Not a stored date: ' . $date);
    }

    /** A moment of another module's public event in UTC, or null when it is an open end. */
    public static function moment(?string $moment): ?string
    {
        return $moment === null ? null : self::date(new \DateTimeImmutable($moment)->setTimezone(new \DateTimeZone('UTC')));
    }

    /** @return array{validFrom: ?string, validTo: ?string} */
    public static function validity(Validity $validity): array
    {
        return [
            'validFrom' => $validity->validFrom == Validity::always()->validFrom ? null : self::date($validity->validFrom),
            'validTo' => $validity->validTo == Validity::always()->validTo ? null : self::date($validity->validTo),
        ];
    }

    /** @param array{validFrom: ?string, validTo: ?string} $validity */
    public static function toValidity(array $validity): Validity
    {
        return Validity::between(
            $validity['validFrom'] === null ? null : self::toDate($validity['validFrom']),
            $validity['validTo'] === null ? null : self::toDate($validity['validTo']),
        );
    }
}
