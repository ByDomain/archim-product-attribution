<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\ReadModel;

use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;

/** The parties behind `productId`, in `role` when given, at `at` (now when null). */
final readonly class FindPartiesOfProduct
{
    public function __construct(
        public ProductId $productId,
        public ?ProductPartyRole $role = null,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
