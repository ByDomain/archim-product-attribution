<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure;

use ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Outbox\PublicEventOutbox;
use ArchIM\Messaging\Republication\PublicEventRepublication;
use ArchIM\Messaging\Republication\RepublicationGateway;
use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\Messaging\Republication\RepublishedPublicEventReceiver;
use ArchIM\ProductAttribution\Fixtures\RecordingDistributedBus;
use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\ProductAttribution\Infrastructure\Converter\ProductPartyLinkEventConverters;
use ArchIM\ProductAttribution\Infrastructure\Converter\ProductPartyLinkIdConverter;
use ArchIM\ProductAttribution\Infrastructure\Party\KnownParties;
use ArchIM\ProductAttribution\Infrastructure\Product\Compositions;
use ArchIM\ProductAttribution\Infrastructure\Product\KnownProducts;
use ArchIM\ProductAttribution\Infrastructure\PublicEvent\ProductAttributionHistory;
use ArchIM\ProductAttribution\Infrastructure\PublicEvent\ProductAttributionPublicEventTranslator;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\DbalProductAttributionQueries;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\DbalProductPartyLinkGraph;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\ProductPartyLinksProjection;
use ArchIM\ProductAttribution\Policy\ProductPartyLinkDefiningPolicy;
use ArchIM\ProductAttribution\Policy\ProductPartyLinkPolicies;
use ArchIM\ProductAttribution\ProductPartyLink;
use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkGateway;
use ArchIM\ProductAttribution\ReadModel\ProductAttributionQueriesGateway;
use ArchIM\Testing\ShortReceiveTimeout;
use Doctrine\DBAL\Connection;
use Ecotone\Dbal\Configuration\DbalConfiguration;
use Ecotone\Dbal\DbalConnection;
use Ecotone\EventSourcing\EventSourcingConfiguration;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\DistributedBus;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\TestCase;

/**
 * Product attribution as it runs in its deployment, for the integration tests: the link stream in the PDO event store,
 * the synchronous read model of links (read by the defining policies through `DbalProductPartyLinkGraph`), the
 * receivers of Product's and Party's public events on the `product_attribution.product_events` and
 * `product_attribution.party_events` DBAL channels, the public event outbox, all on one connection. The Distributed Bus
 * the outbox forwards to is recorded.
 */
final class ProductAttributionDatabase
{
    private static ?DbalConnectionFactory $previous = null;

    public static function databaseDsn(): string
    {
        return getenv('DATABASE_DSN') ?: 'pgsql://archim:archim@localhost:55432/archim_test';
    }

    /** Skips the test locally (fails it in CI) when PostgreSQL is not reachable. */
    public static function requireDatabase(TestCase $test): void
    {
        try {
            self::connection()->executeQuery('SELECT 1');
        } catch (\Throwable $exception) {
            if (getenv('CI') !== false) {
                TestCase::fail('PostgreSQL is not available in CI: ' . $exception->getMessage());
            }
            TestCase::markTestSkipped('PostgreSQL is not available: ' . $exception->getMessage());
        }
    }

    public static function bootstrap(RecordingDistributedBus $distributedBus = new RecordingDistributedBus()): FlowTestSupport
    {
        // PHPUnit keeps every test, and the Ecotone it holds, until the run ends: the previous test's connection is
        // closed here, or the integration suite runs out of PostgreSQL's connections
        self::$previous?->createContext()->getDbalConnection()->close();
        $connectionFactory = self::$previous = new DbalConnectionFactory(self::databaseDsn());
        self::migrate();
        $services = [
            new ProductPartyLinkEventConverters(),
            new ProductPartyLinkIdConverter(),
            new ProductAttributionPublicEventTranslator(),
            new ProductPartyLinksProjection($connectionFactory),
            new DbalProductAttributionQueries($connectionFactory),
            new KnownParties($connectionFactory),
            new KnownProducts($connectionFactory),
            new Compositions($connectionFactory),
            new PublicEventOutbox(),
            new PublicEventRepublication(page: 3), // a small page, so that even a fresh database reads several
            new RepublishedPublicEventReceiver(),
            new JsonArrayConverter(),
        ];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [
                ...self::eventClasses(),
                ProductPartyLink::class, ProductPartyLinkGateway::class,
                ProductAttributionQueriesGateway::class, RepublicationGateway::class,
                ...array_map(get_class(...), $services),
            ],
            containerOrAvailableServices: [
                ...$services,
                ProductPartyLinkGraph::class => new DbalProductPartyLinkGraph($connectionFactory),
                ProductPartyLinkDefiningPolicy::class => ProductPartyLinkPolicies::defaults(),
                DbalConnectionFactory::class => $connectionFactory,
                DistributedBus::class => $distributedBus,
                RepublishableHistories::class => new RepublishableHistories(ProductAttributionHistory::republishable()),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withServiceName('product_attribution')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::DBAL_PACKAGE, ModulePackageList::EVENT_SOURCING_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects(ShortReceiveTimeout::of([
                    DbalConfiguration::createWithDefaults()->withTransactionOnCommandBus(true),
                    EventSourcingConfiguration::createWithDefaults(),
                    ...OutboxConfig::extensionObjects(),
                    ...ProductAttributionConfig::extensionObjects(),
                ])),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    /**
     * What the module's migration will do: the read model of links and the records of the products and parties the
     * defining policies read exist before the first command or event.
     */
    public static function migrate(): void
    {
        foreach ([...ProductPartyLinksProjection::schemaSql(), ...KnownProducts::schemaSql(), ...Compositions::schemaSql(), ...KnownParties::schemaSql()] as $statement) {
            self::connection()->executeStatement($statement);
        }
    }

    /** Handles every message waiting on one of the module's channels. */
    public static function drain(FlowTestSupport $ecotone, string $channel): void
    {
        $ecotone->run($channel, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));
    }

    /** Messages waiting on one of the module's channels (0 before the table exists). */
    public static function waitingMessages(string $channel): int
    {
        try {
            return (int) self::connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return 0;
        }
    }

    /** As if Party's registration of `party` had arrived (the receiver itself is tested in `ProductPartyLinkIntegrationTest`). */
    public static function knowParty(PartyId $party): void
    {
        self::connection()->executeStatement(
            'INSERT INTO ' . KnownParties::TABLE . " (party_id, kind, version, registered_at) VALUES (?, 'organization', 1, now()) ON CONFLICT DO NOTHING",
            [(string) $party],
        );
    }

    /** As if Product's publication of `product` from `from` had arrived (the receiver is tested in `ProductPartyLinkIntegrationTest`). */
    public static function knowProduct(ProductId $product, string $from): void
    {
        self::connection()->executeStatement(
            'INSERT INTO ' . KnownProducts::TABLE . ' (product_id, published_from) VALUES (?, ?) ON CONFLICT DO NOTHING',
            [$product->value, $from],
        );
    }

    /**
     * Messages waiting in an outbox channel.
     *
     * @return list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}>
     */
    public static function waitingIn(string $channel): array
    {
        try {
            $rows = self::connection()->fetchAllAssociative('SELECT body, properties FROM enqueue WHERE queue = ? ORDER BY published_at, id', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return [];
        }

        return array_map(static function (array $row): array {
            $headers = json_decode($row['properties'], true, flags: \JSON_THROW_ON_ERROR);

            return [
                'name' => $headers['public.name'],
                'eventId' => $headers['public.eventId'],
                'occurredAt' => (int) $headers['public.occurredAt'],
                'payload' => json_decode($row['body'], true, flags: \JSON_THROW_ON_ERROR),
                'consumer' => $headers[PublicEventRepublication::CONSUMER] ?? null,
            ];
        }, $rows);
    }

    public static function clearChannel(string $channel): void
    {
        try {
            self::connection()->executeStatement('DELETE FROM enqueue WHERE queue = ?', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
        }
    }

    /** @return list<string> the names an aggregate's events are stored under, in order */
    public static function storedEventNames(string $stream, string $aggregateId): array
    {
        $table = self::connection()->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [$stream]);

        return $table === false ? [] : self::connection()->fetchFirstColumn(\sprintf('SELECT event_name FROM %s WHERE metadata->>\'_aggregate_id\' = ? ORDER BY no', $table), [$aggregateId]);
    }

    public static function connection(): Connection
    {
        return DbalConnection::fromDsn(self::databaseDsn())->createContext()->getDbalConnection();
    }

    /**
     * The module's private events, so that Ecotone stores them under their `#[NamedEvent]` names, as a deployment that
     * scans the namespace does; an event class Ecotone has not resolved is stored under its class name.
     *
     * @return list<class-string>
     */
    private static function eventClasses(): array
    {
        return array_map(static fn(string $file): string => 'ArchIM\\ProductAttribution\\Event\\' . basename($file, '.php'), glob(__DIR__ . '/../../src/Event/*.php') ?: []);
    }
}
