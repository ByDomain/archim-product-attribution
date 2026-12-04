<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution;

use ArchIM\ProductAttribution\Fixtures\InMemoryProductPartyLinkGraph;
use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\ProductAttribution\Infrastructure\Converter\ProductPartyLinkIdConverter;
use ArchIM\ProductAttribution\Infrastructure\PublicEvent\ProductAttributionPublicEventTranslator;
use ArchIM\ProductAttribution\Policy\ProductPartyLinkDefiningPolicy;
use ArchIM\ProductAttribution\Policy\ProductPartyLinkPolicies;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkGateway;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;

/**
 * Product attribution in memory: links in the in-memory event-sourced repository, the graph the policies read in
 * memory (`InMemoryProductPartyLinkGraph`), public events recorded. Classes are listed, not scanned, so the database
 * read models and the receivers of Product's and Party's events stay out (they are tested on PostgreSQL).
 */
final class ProductAttributionTestSupport
{
    public static function bootstrap(
        ?ProductPartyLinkDefiningPolicy $policy = null,
        InMemoryProductPartyLinkGraph $graph = new InMemoryProductPartyLinkGraph(),
    ): FlowTestSupport {
        $services = [new ProductAttributionPublicEventTranslator(), new ProductPartyLinkIdConverter(), $graph];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [ProductPartyLink::class, ProductPartyLinkGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [
                ...$services,
                ProductPartyLinkGraph::class => $graph,
                ProductPartyLinkDefiningPolicy::class => $policy ?? ProductPartyLinkPolicies::defaults(),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects(ProductAttributionConfig::inMemory()),
            addInMemoryEventSourcedRepository: true,
        );
    }

    public static function links(FlowTestSupport $ecotone): ProductPartyLinkGateway
    {
        return $ecotone->getGateway(ProductPartyLinkGateway::class);
    }
}
