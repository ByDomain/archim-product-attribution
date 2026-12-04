<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\PublishedLanguage;

/**
 * The public events of Product attribution a consumer deployed later may have re-published to it (ADR 0010), part of
 * its published language. Every public event of Product attribution is a fact that builds state, so all of them may be
 * re-published; `ContractTest` keeps the list in step with the schemas.
 */
final class RepublishablePublicEvents
{
    public const array PUBLIC_EVENTS = [
        PublicEvent\ProductPartyLinkAdded::PUBLIC_NAME,
        PublicEvent\ProductPartyLinkInvalidated::PUBLIC_NAME,
    ];
}
