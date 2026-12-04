<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\ReadModel;

use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;

/** The products `party` stands behind, in `role` when given, at `at` (now when null). */
final readonly class FindProductsOfParty
{
    public function __construct(
        public PartyId $party,
        public ?ProductPartyRole $role = null,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
