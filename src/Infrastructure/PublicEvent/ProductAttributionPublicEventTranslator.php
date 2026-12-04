<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\PublicEvent;

use ArchIM\Messaging\SourceEvent;
use ArchIM\ProductAttribution\Event;
use ArchIM\ProductAttribution\PublishedLanguage\PublicEvent;
use ArchIM\Validity;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\EventBus;

/** Translates Product attribution's private events into its public events, inside the command transaction. */
final class ProductAttributionPublicEventTranslator
{
    #[EventHandler(listenTo: Event\ProductPartyLinkAdded::NAME, endpointId: 'product_attribution.public_event.link_added')]
    public function linkAdded(Event\ProductPartyLinkAdded $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $always = Validity::always();

        $eventBus->publish(
            new PublicEvent\ProductPartyLinkAdded(
                id: $source->aggregateId,
                version: $source->version,
                product: $event->product->toArray(),
                role: $event->role->name,
                party: (string) $event->party,
                validFrom: $event->validity->validFrom == $always->validFrom ? null : $event->validity->validFrom,
                validTo: $event->validity->validTo == $always->validTo ? null : $event->validity->validTo,
            ),
            metadata: $source->publicMetadata(),
        );
    }

    #[EventHandler(listenTo: Event\ProductPartyLinkInvalidated::NAME, endpointId: 'product_attribution.public_event.link_invalidated')]
    public function linkInvalidated(Event\ProductPartyLinkInvalidated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);

        $eventBus->publish(
            new PublicEvent\ProductPartyLinkInvalidated($source->aggregateId, $source->version, $event->product->toArray(), $event->role->name, (string) $event->party, $event->validTo),
            metadata: $source->publicMetadata(),
        );
    }
}
