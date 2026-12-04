<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Event;

use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use ArchIM\Validity;
use Ecotone\Modelling\Attribute\NamedEvent;

/** `party` is the `role` of `product` for `validity` (both ends inclusive). */
#[NamedEvent(self::NAME)]
final readonly class ProductPartyLinkAdded
{
    public const string NAME = 'product_attribution.product_party_link_added';

    public function __construct(
        public ProductPartyLinkId $linkId,
        public ProductId $product,
        public ProductPartyRole $role,
        public PartyId $party,
        public Validity $validity,
        public \DateTimeImmutable $addedAt,
    ) {}
}
