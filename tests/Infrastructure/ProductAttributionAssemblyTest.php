<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure;

use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\ProductAttribution\Infrastructure\Party\KnownParties;
use ArchIM\ProductAttribution\Infrastructure\Product\Compositions;
use ArchIM\ProductAttribution\Infrastructure\Product\KnownProducts;
use ArchIM\ProductAttribution\Infrastructure\PublicEvent\ProductAttributionHistory;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\DbalProductPartyLinkGraph;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\ProductPartyLinksProjection;
use ArchIM\ProductAttribution\Policy\AllLinkPolicies;
use ArchIM\ProductAttribution\Policy\ProductPartyLinkDefiningPolicy;
use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductAttributionAssemblyTest extends TestCase
{
    /** @return iterable<string, array{string, class-string, class-string}> */
    public static function ports(): iterable
    {
        yield 'link policy: the rules every customer needs' => [ProductPartyLinkDefiningPolicy::class, ProductPartyLinkDefiningPolicy::class, AllLinkPolicies::class];
        yield 'graph of the read models' => [ProductPartyLinkGraph::class, ProductPartyLinkGraph::class, DbalProductPartyLinkGraph::class];
    }

    /**
     * @param class-string $interface
     * @param class-string $default
     */
    #[Test]
    #[DataProvider('ports')]
    public function a_port_has_a_default_under_its_service_id(string $id, string $interface, string $default): void
    {
        $assembly = new ProductAttributionAssembly();

        self::assertSame($interface, $assembly->ports()[$id] ?? null);
        self::assertSame($default, $assembly->port($id, self::connectionFactory())::class);
    }

    #[Test]
    public function the_ports_are_those_listed(): void
    {
        self::assertSame([ProductPartyLinkDefiningPolicy::class, ProductPartyLinkGraph::class], array_keys(new ProductAttributionAssembly()->ports()));
    }

    #[Test]
    public function a_service_id_that_is_not_a_port_has_no_default(): void
    {
        $this->expectExceptionMessage('Product attribution has no port ' . DbalProductPartyLinkGraph::class);

        new ProductAttributionAssembly()->port(DbalProductPartyLinkGraph::class, self::connectionFactory());
    }

    #[Test]
    public function the_module_is_reached_at_its_name_and_resolved_from_its_namespace(): void
    {
        $assembly = new ProductAttributionAssembly();

        self::assertSame('product_attribution', $assembly->name());
        self::assertSame(['ArchIM\ProductAttribution'], $assembly->namespaces());
    }

    /** Party's and Product's public events are received on channels of the module's own, in the kernel's database. */
    #[Test]
    public function its_channels_receive_party_s_and_product_s_events(): void
    {
        $channels = array_map(static fn(object $channel): string => $channel instanceof DbalBackedMessageChannelBuilder ? $channel->getMessageChannelName() : $channel::class, new ProductAttributionAssembly()->extensionObjects());

        self::assertSame([ProductAttributionConfig::PRODUCT_EVENTS, ProductAttributionConfig::PARTY_EVENTS], $channels);
    }

    /** Every statement of each table the policies read, its indexes too, before the first event of Product or Party. */
    #[Test]
    public function its_migration_creates_the_tables_the_policies_read(): void
    {
        self::assertSame(
            [...ProductPartyLinksProjection::schemaSql(), ...KnownProducts::schemaSql(), ...Compositions::schemaSql(), ...KnownParties::schemaSql()],
            new ProductAttributionAssembly()->schemaSql(),
        );
    }

    #[Test]
    public function it_re_publishes_its_history(): void
    {
        self::assertEquals(ProductAttributionHistory::republishable(), new ProductAttributionAssembly()->republishableHistory());
    }

    private static function connectionFactory(): DbalConnectionFactory
    {
        return new DbalConnectionFactory('pgsql://archim:archim@localhost:1/none');
    }
}
