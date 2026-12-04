<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/** The link `id` (`party` as `role` of `product`) holds no more after `validTo` (inclusive). */
final readonly class ProductPartyLinkInvalidated implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.product_attribution.product_party_link_invalidated';

    /** @param array{type: string, value: string} $product */
    public function __construct(
        public string $id,
        public int $version,
        public array $product,
        public string $role,
        public string $party,
        public \DateTimeImmutable $validTo,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
