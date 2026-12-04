<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/**
 * `party` is the `role` of `product` (manufacturer, brand owner, importer, …) from `validFrom` to `validTo` (both
 * inclusive; null is open). `role` is Product attribution's vocabulary, not a role of the party in Party; `product` is
 * the `{type, value}` identifier from Product's public events and `party` the party id from Party's. `id` is the link
 * id.
 */
final readonly class ProductPartyLinkAdded implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.product_attribution.product_party_link_added';

    /** @param array{type: string, value: string} $product */
    public function __construct(
        public string $id,
        public int $version,
        public array $product,
        public string $role,
        public string $party,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
