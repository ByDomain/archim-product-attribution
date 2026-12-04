<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Policy;

use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProposedProductPartyLink;

/** The same party is not linked in the same role to the same product twice for overlapping periods. */
final readonly class NoDuplicateLink implements ProductPartyLinkDefiningPolicy
{
    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        if ($graph->overlapping($proposed->product, $proposed->role, $proposed->party, $proposed->validity) === 0) {
            return null;
        }

        return \sprintf('Party %s is already the %s of %s for an overlapping period', $proposed->party, $proposed->role, $proposed->product);
    }
}
