<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Policy;

use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProposedProductPartyLink;

/** Allows a link when every policy allows it; reports the first violation. */
final readonly class AllLinkPolicies implements ProductPartyLinkDefiningPolicy
{
    /** @var list<ProductPartyLinkDefiningPolicy> */
    private array $policies;

    public function __construct(ProductPartyLinkDefiningPolicy ...$policies)
    {
        $this->policies = array_values($policies);
    }

    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        foreach ($this->policies as $policy) {
            $violation = $policy->violationOf($proposed, $graph);
            if ($violation !== null) {
                return $violation;
            }
        }

        return null;
    }
}
