<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\ReadModel;

use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;

/**
 * The parties behind the components of `productId`, down to the last level, in `role` when given (for example the
 * manufacturers of a pen's components), at `at` (now when null). Components without such a link are left out.
 */
final readonly class FindPartiesOfComponents
{
    public function __construct(
        public ProductId $productId,
        public ?ProductPartyRole $role = null,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
