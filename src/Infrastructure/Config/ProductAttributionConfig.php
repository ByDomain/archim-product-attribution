<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Config;

use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;

/**
 * Channels of Product attribution, internal to it, so DBAL channels in its database. The runtime package loads
 * `extensionObjects()` and runs their consumers (`ecotone:run <channel>`); model tests use `inMemory()` instead.
 *
 * - `product_attribution.product_events` carries Product's public events Product attribution follows
 *   (`KnownProducts`, `Compositions`), received over the Distributed Bus, so that a failure is retried without blocking
 *   other consumers.
 * - `product_attribution.party_events` carries Party's public events it follows (`KnownParties`).
 */
final class ProductAttributionConfig
{
    public const string PRODUCT_EVENTS = 'product_attribution.product_events';
    public const string PARTY_EVENTS = 'product_attribution.party_events';

    /** @return list<object> */
    public static function extensionObjects(): array
    {
        return [DbalBackedMessageChannelBuilder::create(self::PRODUCT_EVENTS), DbalBackedMessageChannelBuilder::create(self::PARTY_EVENTS)];
    }

    /** @return list<object> */
    public static function inMemory(): array
    {
        return [SimpleMessageChannelBuilder::createQueueChannel(self::PRODUCT_EVENTS), SimpleMessageChannelBuilder::createQueueChannel(self::PARTY_EVENTS)];
    }
}
