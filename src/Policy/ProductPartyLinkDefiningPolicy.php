<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Policy;

use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProposedProductPartyLink;

/**
 * Decides whether a product–party link may be defined. Policies are composed (`AllLinkPolicies`) and configured per
 * customer; `ProductPartyLinkPolicies::defaults()` holds the rules every customer needs.
 */
interface ProductPartyLinkDefiningPolicy
{
    /** @return string|null why the link is not allowed, or null when it is */
    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string;
}
