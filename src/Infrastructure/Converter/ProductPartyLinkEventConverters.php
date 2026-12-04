<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Converter;

use ArchIM\ProductAttribution\Event\ProductPartyLinkAdded;
use ArchIM\ProductAttribution\Event\ProductPartyLinkInvalidated;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of the `product_attribution_link` stream for the event store, in the shape
 * described by `StoredValues`; changing it needs an upcaster for the events already stored.
 */
final class ProductPartyLinkEventConverters
{
    #[Converter]
    public function fromProductPartyLinkAdded(ProductPartyLinkAdded $event): array
    {
        return [
            'linkId' => (string) $event->linkId,
            'product' => $event->product->toArray(),
            'role' => $event->role->name,
            'party' => (string) $event->party,
            'validity' => StoredValues::validity($event->validity),
            'addedAt' => StoredValues::date($event->addedAt),
        ];
    }

    #[Converter]
    public function toProductPartyLinkAdded(array $event): ProductPartyLinkAdded
    {
        return new ProductPartyLinkAdded(
            ProductPartyLinkId::ofString($event['linkId']),
            ProductId::fromArray($event['product']),
            ProductPartyRole::of($event['role']),
            PartyId::ofString($event['party']),
            StoredValues::toValidity($event['validity']),
            StoredValues::toDate($event['addedAt']),
        );
    }

    #[Converter]
    public function fromProductPartyLinkInvalidated(ProductPartyLinkInvalidated $event): array
    {
        return [
            'linkId' => (string) $event->linkId,
            'product' => $event->product->toArray(),
            'role' => $event->role->name,
            'party' => (string) $event->party,
            'validTo' => StoredValues::date($event->validTo),
            'invalidatedAt' => StoredValues::date($event->invalidatedAt),
        ];
    }

    #[Converter]
    public function toProductPartyLinkInvalidated(array $event): ProductPartyLinkInvalidated
    {
        return new ProductPartyLinkInvalidated(
            ProductPartyLinkId::ofString($event['linkId']),
            ProductId::fromArray($event['product']),
            ProductPartyRole::of($event['role']),
            PartyId::ofString($event['party']),
            StoredValues::toDate($event['validTo']),
            StoredValues::toDate($event['invalidatedAt']),
        );
    }
}
