<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\ReadModel;

use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;

/**
 * `party` is the `role` of `component`, a component of the assembly asked about at `level` (1 is a direct component),
 * used in `assembly`.
 */
final readonly class ComponentPartyRecord
{
    public function __construct(
        public ProductId $component,
        public ProductId $assembly,
        public int $level,
        public ProductPartyRole $role,
        public PartyId $party,
    ) {}
}
