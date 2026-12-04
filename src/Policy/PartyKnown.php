<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Policy;

use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProposedProductPartyLink;

/**
 * The party is registered in Party, as far as Product attribution knows from Party's public events. Only its existence
 * is checked: the role of the link is Product attribution's vocabulary, not a role of the party. A party registered a
 * moment ago may not be known yet; the caller retries (ADR 0021).
 */
final readonly class PartyKnown implements ProductPartyLinkDefiningPolicy
{
    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        if ($graph->isPartyKnown($proposed->party)) {
            return null;
        }

        return \sprintf('Party %s is not known (yet) from Party\'s public events', $proposed->party);
    }
}
