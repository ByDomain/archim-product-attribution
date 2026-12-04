<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\ReadModel;

use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;

/** `party` is the `role` of `product`, valid from `validFrom` to `validTo` (both inclusive, null is open). */
final readonly class ProductPartyLinkRecord
{
    public function __construct(
        public ProductPartyLinkId $linkId,
        public ProductId $product,
        public ProductPartyRole $role,
        public PartyId $party,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
    ) {}
}
