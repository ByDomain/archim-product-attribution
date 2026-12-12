<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure;

use ArchIM\Messaging\Assembly\ModuleAssembly;
use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\ProductAttribution\Infrastructure\Party\KnownParties;
use ArchIM\ProductAttribution\Infrastructure\Product\Compositions;
use ArchIM\ProductAttribution\Infrastructure\Product\KnownProducts;
use ArchIM\ProductAttribution\Infrastructure\PublicEvent\ProductAttributionHistory;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\DbalProductPartyLinkGraph;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\ProductPartyLinksProjection;
use ArchIM\ProductAttribution\Policy\ProductPartyLinkDefiningPolicy;
use ArchIM\ProductAttribution\Policy\ProductPartyLinkPolicies;
use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use Interop\Queue\ConnectionFactory;

/**
 * Product attribution in a deployment (ADR 0024): its namespace, its ports with their defaults (the rules every
 * customer needs for links, `ProductPartyLinkPolicies::defaults()`, against the graph of its read models), its channels
 * receiving Party's and Product's public events, its migration and its history (ADR 0010).
 */
final class ProductAttributionAssembly implements ModuleAssembly
{
    public const string NAME = 'product_attribution';

    public function name(): string
    {
        return self::NAME;
    }

    public function namespaces(): array
    {
        return ['ArchIM\ProductAttribution'];
    }

    public function ports(): array
    {
        return [
            ProductPartyLinkDefiningPolicy::class => ProductPartyLinkDefiningPolicy::class,
            ProductPartyLinkGraph::class => ProductPartyLinkGraph::class,
        ];
    }

    public function port(string $id, ConnectionFactory $connectionFactory): object
    {
        return match ($id) {
            ProductPartyLinkDefiningPolicy::class => ProductPartyLinkPolicies::defaults(),
            ProductPartyLinkGraph::class => new DbalProductPartyLinkGraph($connectionFactory),
            default => throw new \InvalidArgumentException(\sprintf('Product attribution has no port %s', $id)),
        };
    }

    /** `product_attribution.product_events` and `product_attribution.party_events`. */
    public function extensionObjects(): array
    {
        return ProductAttributionConfig::extensionObjects();
    }

    /**
     * The tables the defining policies read in a command's transaction, before any event of Product or Party may have
     * been received: the links, the published products, the compositions and the known parties.
     */
    public function schemaSql(): array
    {
        return [...ProductPartyLinksProjection::schemaSql(), ...KnownProducts::schemaSql(), ...Compositions::schemaSql(), ...KnownParties::schemaSql()];
    }

    public function republishableHistory(): RepublishableHistory
    {
        return ProductAttributionHistory::republishable();
    }
}
