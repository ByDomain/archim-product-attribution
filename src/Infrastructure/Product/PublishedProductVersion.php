<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Product;

/**
 * Product attribution's reading of Product's `*_version_published` events, an anti-corruption layer: only the
 * definition's id (the value of its identifier), the fact version, the version number and the moment it is valid from,
 * in UTC. The published definition itself is not needed. Product's classes are never used; only its schemas are shared.
 */
final readonly class PublishedProductVersion
{
    public const string PRODUCT_TYPE = 'public.product.product_type_version_published';
    public const string PACKAGE_TYPE = 'public.product.package_type_version_published';

    private function __construct(
        public string $product,
        public int $version,
        public int $versionNumber,
        public \DateTimeImmutable $validFrom,
    ) {}

    /** @param array<string, mixed> $payload as it arrives, decoded JSON */
    public static function fromPayload(string $publicName, array $payload): self
    {
        if (!\in_array($publicName, [self::PRODUCT_TYPE, self::PACKAGE_TYPE], true)) {
            throw new \InvalidArgumentException('Not a published version of a definition: ' . $publicName);
        }

        return new self(
            $payload['id'],
            (int) $payload['version'],
            (int) $payload['versionNumber'],
            new \DateTimeImmutable($payload['validFrom'])->setTimezone(new \DateTimeZone('UTC')),
        );
    }
}
