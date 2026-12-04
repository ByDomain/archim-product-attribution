<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Policy;

use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\ProposedProductPartyLink;
use Assert\Assertion;

/** A customer rule: at most `limit` parties in `role` of one product at a time, for example one brand owner. */
final readonly class LimitOfPartiesInRole implements ProductPartyLinkDefiningPolicy
{
    public function __construct(
        private ProductPartyRole $role,
        private int $limit,
    ) {
        Assertion::greaterOrEqualThan($limit, 1, 'The limit must be at least 1');
    }

    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        if (!$proposed->role->equals($this->role) || $graph->inRole($proposed->product, $this->role, $proposed->validity) < $this->limit) {
            return null;
        }

        return \sprintf('%s already has %d %s', $proposed->product, $this->limit, $this->role);
    }
}
