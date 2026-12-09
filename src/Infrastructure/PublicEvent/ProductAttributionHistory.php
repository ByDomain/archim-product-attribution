<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\PublicEvent;

use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\ProductAttribution\ProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\RepublishablePublicEvents;

/**
 * Product attribution's history for a consumer deployed after it published, Catalog first of all (ADR 0010): the
 * links. The runtime registers `republishable()` among the `RepublishableHistories` of its kernel.
 */
final class ProductAttributionHistory
{
    public static function republishable(): RepublishableHistory
    {
        return new RepublishableHistory(
            [ProductPartyLink::STREAM],
            new ProductAttributionPublicEventTranslator(),
            RepublishablePublicEvents::PUBLIC_EVENTS,
        );
    }
}
