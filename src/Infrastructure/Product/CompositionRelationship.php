<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Product;

use ArchIM\ProductAttribution\Infrastructure\Converter\StoredValues;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;

/**
 * Product attribution's reading of Product's `product_relationship_added` and `…_invalidated` events, an
 * anti-corruption layer: the relationship's id, fact version and type, the assembly (`from`) and the component (`to`)
 * as Product attribution's `ProductId`, and the ends of its validity in UTC (null is open; an invalidation carries only
 * its end). Only `CONSISTS_OF` matters here: the parties of an assembly's components.
 */
final readonly class CompositionRelationship
{
    public const string ADDED = 'public.product.product_relationship_added';
    public const string INVALIDATED = 'public.product.product_relationship_invalidated';
    public const string CONSISTS_OF = 'CONSISTS_OF';

    private function __construct(
        public string $relationship,
        public int $version,
        public string $type,
        public ProductId $assembly,
        public ProductId $component,
        public ?string $validFrom,
        public ?string $validTo,
    ) {}

    /** @param array<string, mixed> $payload as it arrives, decoded JSON */
    public static function fromPayload(string $publicName, array $payload): self
    {
        if (!\in_array($publicName, [self::ADDED, self::INVALIDATED], true)) {
            throw new \InvalidArgumentException('Not a relationship between products: ' . $publicName);
        }

        return new self(
            $payload['id'],
            (int) $payload['version'],
            $payload['type'],
            ProductId::fromArray($payload['from']),
            ProductId::fromArray($payload['to']),
            $publicName === self::ADDED ? StoredValues::moment($payload['validFrom']) : null,
            StoredValues::moment($payload['validTo']),
        );
    }

    public function isComposition(): bool
    {
        return $this->type === self::CONSISTS_OF;
    }
}
