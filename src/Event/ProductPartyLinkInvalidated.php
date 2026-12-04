<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Event;

use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The link holds no more after `validTo` (the business date); `invalidatedAt` is the date of the operation. */
#[NamedEvent(self::NAME)]
final readonly class ProductPartyLinkInvalidated
{
    public const string NAME = 'product_attribution.product_party_link_invalidated';

    public function __construct(
        public ProductPartyLinkId $linkId,
        public ProductId $product,
        public ProductPartyRole $role,
        public PartyId $party,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}
}
