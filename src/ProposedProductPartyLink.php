<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution;

use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\Validity;

/** A link asked for, before the defining policies allow it: `party` is the `role` of `product` during `validity`. */
final readonly class ProposedProductPartyLink
{
    public function __construct(
        public ProductId $product,
        public ProductPartyRole $role,
        public PartyId $party,
        public Validity $validity,
    ) {}
}
