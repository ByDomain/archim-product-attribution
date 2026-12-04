<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Converter;

use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use Ecotone\Messaging\Attribute\Converter;

/** The product–party link's aggregate identifier in the event store metadata (`_aggregate_id`). */
final class ProductPartyLinkIdConverter
{
    #[Converter]
    public function convertTo(string|\Stringable $value): ProductPartyLinkId
    {
        return ProductPartyLinkId::ofString((string) $value);
    }

    #[Converter]
    public function convertFrom(ProductPartyLinkId $id): string
    {
        return (string) $id;
    }
}
