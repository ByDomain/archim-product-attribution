<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\PublishedLanguage\Command;

use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/**
 * The link holds no more after `validTo` (a business date, inclusive). An invalidation only shortens the validity: a
 * `validTo` before its start or not before its current end changes nothing, so repeating it is harmless.
 */
final readonly class InvalidateProductPartyLink
{
    public function __construct(
        #[TargetIdentifier]
        public ProductPartyLinkId $linkId,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}
}
