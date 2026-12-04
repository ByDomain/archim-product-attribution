<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Policy;

use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProposedProductPartyLink;

/**
 * The product is published for some time within the link's validity, as far as Product attribution knows from Product's
 * public events: a draft is not enough. A product published a moment ago may not be known yet; the caller retries.
 */
final readonly class ProductPublished implements ProductPartyLinkDefiningPolicy
{
    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        if ($graph->isProductPublishedDuring($proposed->product, $proposed->validity)) {
            return null;
        }

        return \sprintf('Product %s has no definition published during the link', $proposed->product);
    }
}
