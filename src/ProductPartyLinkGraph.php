<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution;

use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\Validity;

/**
 * What the defining policies of product–party links need to know. In a deployment it reads the links, written in the
 * command's transaction, and Product attribution's own records of the products Product published and of the parties
 * Party registered, fed asynchronously by their public events: a product published or a party registered a moment ago
 * may not be known yet (ADR 0021).
 */
interface ProductPartyLinkGraph
{
    /** The product's definition is published for some time within `validity`, as far as Product's public events tell. */
    public function isProductPublishedDuring(ProductId $product, Validity $validity): bool;

    /** Party has published the registration of the party, and Product attribution has received it. */
    public function isPartyKnown(PartyId $party): bool;

    /** Links of `party` as `role` of `product` whose validity overlaps `validity`. */
    public function overlapping(ProductId $product, ProductPartyRole $role, PartyId $party, Validity $validity): int;

    /** Links of any party as `role` of `product` whose validity overlaps `validity`. */
    public function inRole(ProductId $product, ProductPartyRole $role, Validity $validity): int;
}
