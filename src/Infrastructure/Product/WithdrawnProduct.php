<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Product;

/**
 * Product attribution's reading of Product's `*_withdrawn` events, an anti-corruption layer: the definition's id (the
 * value of its identifier), the fact version and the moment from which no version is valid (exclusive end of the last
 * version), in UTC.
 */
final readonly class WithdrawnProduct
{
    public const string PRODUCT_TYPE = 'public.product.product_type_withdrawn';
    public const string PACKAGE_TYPE = 'public.product.package_type_withdrawn';

    private function __construct(
        public string $product,
        public int $version,
        public \DateTimeImmutable $withdrawnFrom,
    ) {}

    /** @param array<string, mixed> $payload as it arrives, decoded JSON */
    public static function fromPayload(string $publicName, array $payload): self
    {
        if (!\in_array($publicName, [self::PRODUCT_TYPE, self::PACKAGE_TYPE], true)) {
            throw new \InvalidArgumentException('Not a withdrawal of a definition: ' . $publicName);
        }

        return new self(
            $payload['id'],
            (int) $payload['version'],
            new \DateTimeImmutable($payload['withdrawnFrom'])->setTimezone(new \DateTimeZone('UTC')),
        );
    }
}
