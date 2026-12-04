<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\PublishedLanguage\Command;

use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use ArchIM\Validity;

/**
 * `party` is the `role` of `product` (its manufacturer, brand owner, importer, …) for `validity` (both ends inclusive).
 * Allowed by the configured `ProductPartyLinkDefiningPolicy`.
 */
final readonly class AddProductPartyLink
{
    public Validity $validity;

    public function __construct(
        public ProductPartyLinkId $linkId,
        public ProductId $product,
        public ProductPartyRole $role,
        public PartyId $party,
        public \DateTimeImmutable $addedAt,
        ?Validity $validity = null,
    ) {
        $this->validity = $validity ?? Validity::always();
    }
}
