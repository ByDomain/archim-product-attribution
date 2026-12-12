<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Contract\Product\ProductContract;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\ProductAttribution\Fixtures\RecordingDistributedBus;
use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\ProductAttribution\Infrastructure\Party\KnownParties;
use ArchIM\ProductAttribution\Infrastructure\Party\RegisteredParty;
use ArchIM\ProductAttribution\Infrastructure\Product\CompositionRelationship;
use ArchIM\ProductAttribution\Infrastructure\Product\Compositions;
use ArchIM\ProductAttribution\Infrastructure\Product\PublishedProductVersion;
use ArchIM\ProductAttribution\Infrastructure\Product\WithdrawnProduct;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\Command\AddProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\Command\InvalidateProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\ContractTest;
use ArchIM\ProductAttribution\PublishedLanguage\Exception\ProductPartyLinkNotAllowed;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkGateway;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use ArchIM\ProductAttribution\ReadModel\ComponentPartyRecord;
use ArchIM\ProductAttribution\ReadModel\FindPartiesOfComponents;
use ArchIM\ProductAttribution\ReadModel\FindPartiesOfProduct;
use ArchIM\ProductAttribution\ReadModel\FindProductsOfParty;
use ArchIM\ProductAttribution\ReadModel\ProductAttributionQueriesGateway;
use ArchIM\ProductAttribution\ReadModel\ProductPartyLinkRecord;
use ArchIM\Testing\JsonSchemaContract;
use ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * Product–party links on real PostgreSQL: Party's registrations and Product's publications, withdrawals and
 * compositions received on Product attribution's own DBAL channels into its records of them, the defining policies
 * reading those records, and the queries over the pen of the Product card: who makes each component of the pen.
 *
 * The public events are published here on the local bus with the payload already an array, built from the examples of
 * their owners' schemas; the JSON decoding of a Distributed Bus delivery (`JsonArrayConverter`) belongs to the runtime
 * package. That the handlers are `#[Distributed]` is checked by `ArchitectureTest`.
 */
#[Group('integration')]
final class ProductPartyLinkIntegrationTest extends TestCase
{
    private const string PARTY_SCHEMAS = PartyContract::PUBLIC_EVENTS;
    private const string PRODUCT_SCHEMAS = ProductContract::PUBLIC_EVENTS;
    private const string AT = '2026-11-10T09:00:00+00:00';
    private const string PUBLISHED_FROM = '2026-12-01T00:00:00+00:00';
    private const string ASKED_AT = '2027-01-15T12:00:00+00:00';

    protected function setUp(): void
    {
        ProductAttributionDatabase::requireDatabase($this);
    }

    #[Test]
    public function a_party_registered_in_party_becomes_known_through_the_module_s_own_channel_once(): void
    {
        $ecotone = ProductAttributionDatabase::bootstrap();
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PARTY_EVENTS);
        $refill = self::product();
        ProductAttributionDatabase::knowProduct($refill, self::PUBLISHED_FROM);
        $party = PartyId::random();
        $add = new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT));

        try {
            $this->links($ecotone)->add($add);
            self::fail('The party is not known before its registration arrives');
        } catch (ProductPartyLinkNotAllowed) {
        }
        $eventId = Uuid::uuid4()->toString();
        $this->receiveRegistration($ecotone, $party, $eventId);
        $this->receiveRegistration($ecotone, $redelivered = PartyId::random(), $eventId);
        self::assertSame(2, ProductAttributionDatabase::waitingMessages(ProductAttributionConfig::PARTY_EVENTS), 'waiting on the module\'s channel, not handled in the delivery');
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PARTY_EVENTS);
        $this->receiveRegistration($ecotone, $party, Uuid::uuid4()->toString(), version: 5);
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PARTY_EVENTS);

        self::assertFalse(
            ProductAttributionDatabase::connection()->fetchOne('SELECT 1 FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $redelivered]),
            'a delivery repeating a public event id is dropped, whatever it carries',
        );
        self::assertSame(
            ['kind' => 'organization', 'version' => 1],
            ProductAttributionDatabase::connection()->fetchAssociative('SELECT kind, version FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $party]),
            'a repeated registration under a new event id changes nothing',
        );
        $this->links($ecotone)->add($add);
        self::assertSame([(string) $party], array_map(static fn(ProductPartyLinkRecord $link): string => (string) $link->party, $this->queries($ecotone)->partiesOf(new FindPartiesOfProduct($refill))));
    }

    #[Test]
    public function a_product_is_linked_only_while_product_has_it_published_whatever_the_order_of_its_events(): void
    {
        $ecotone = ProductAttributionDatabase::bootstrap();
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PRODUCT_EVENTS);
        ProductAttributionDatabase::knowParty($party = PartyId::random());
        [$pen, $withdrawnFirst] = [self::product(), self::product()];
        $add = static fn(ProductId $product, Validity $validity): AddProductPartyLink => new AddProductPartyLink(ProductPartyLinkId::random(), $product, ProductPartyRole::manufacturer(), $party, self::date(self::AT), $validity);

        try {
            $this->links($ecotone)->add($add($pen, Validity::always()));
            self::fail('The product is not known before its publication arrives');
        } catch (ProductPartyLinkNotAllowed) {
        }
        $this->receiveProductEvent($ecotone, PublishedProductVersion::PACKAGE_TYPE, ['id' => $pen->value, 'versionNumber' => 2, 'validFrom' => '2027-03-01T00:00:00.000000+00:00']);
        $this->receiveProductEvent($ecotone, PublishedProductVersion::PRODUCT_TYPE, ['id' => $pen->value, 'versionNumber' => 1, 'validFrom' => '2026-12-01T02:00:00.000000+02:00']);
        $this->receiveProductEvent($ecotone, WithdrawnProduct::PRODUCT_TYPE, ['id' => $pen->value, 'withdrawnFrom' => '2027-09-01T00:00:00.000000+00:00']);
        $this->receiveProductEvent($ecotone, WithdrawnProduct::PACKAGE_TYPE, ['id' => $withdrawnFirst->value, 'withdrawnFrom' => '2027-09-01T00:00:00.000000+00:00']);
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PRODUCT_EVENTS);

        $this->links($ecotone)->add($add($pen, Validity::between(self::date('2026-12-01T00:00:00+00:00'), self::date('2026-12-01T00:00:00+00:00'))));
        foreach ([
            'before the first version, in UTC' => [$pen, Validity::between(null, self::date('2026-11-30T23:59:59+00:00'))],
            'from the withdrawal' => [$pen, Validity::from(self::date('2027-09-01T00:00:00+00:00'))],
            'withdrawn before any version arrived' => [$withdrawnFirst, Validity::always()],
        ] as $case => [$product, $validity]) {
            try {
                $this->links($ecotone)->add($add($product, $validity));
                self::fail('Rejected: ' . $case);
            } catch (ProductPartyLinkNotAllowed $exception) {
                self::assertStringContainsString('has no definition published during the link', $exception->getMessage(), $case);
            }
        }
        $this->receiveProductEvent($ecotone, PublishedProductVersion::PRODUCT_TYPE, ['id' => $withdrawnFirst->value, 'versionNumber' => 1, 'validFrom' => '2026-12-01T00:00:00.000000+00:00']);
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PRODUCT_EVENTS);
        $this->links($ecotone)->add($add($withdrawnFirst, Validity::between(null, self::date('2027-08-31T23:59:59+00:00'))));
    }

    #[Test]
    public function the_manufacturers_of_every_component_of_an_assembly_are_listed_down_to_the_last_level(): void
    {
        $ecotone = ProductAttributionDatabase::bootstrap();
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PRODUCT_EVENTS);
        [$pen, $refill, $spring, $barrel, $clip, $case] = [self::product(), self::product(), self::product(), self::product(), self::product(), self::product()];
        foreach ([$pen, $refill, $spring, $barrel, $clip, $case] as $product) {
            ProductAttributionDatabase::knowProduct($product, self::PUBLISHED_FROM);
        }
        $this->compose($ecotone, $pen, $refill);
        $this->compose($ecotone, $pen, $spring);
        $this->compose($ecotone, $pen, $barrel);
        $this->compose($ecotone, $barrel, $clip);
        $this->compose($ecotone, $pen, $case, 'COMPATIBLE_WITH');
        $ended = Uuid::uuid4()->toString();
        $this->receiveProductEvent($ecotone, CompositionRelationship::INVALIDATED, ['id' => $ended, 'version' => 2, 'from' => $pen->toArray(), 'type' => 'CONSISTS_OF', 'to' => $case->toArray(), 'validTo' => '2026-12-31T23:59:59.000000+00:00']);
        $this->compose($ecotone, $pen, $case, id: $ended);
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PRODUCT_EVENTS);
        foreach ([$inkWorks, $springCo, $plast, $metal, $brand, $boxes] = [PartyId::random(), PartyId::random(), PartyId::random(), PartyId::random(), PartyId::random(), PartyId::random()] as $party) {
            ProductAttributionDatabase::knowParty($party);
        }
        $this->link($ecotone, $refill, 'manufacturer', $inkWorks);
        $this->link($ecotone, $spring, 'manufacturer', $springCo);
        $this->link($ecotone, $barrel, 'manufacturer', $plast);
        $this->link($ecotone, $clip, 'manufacturer', $metal);
        $this->link($ecotone, $clip, 'importer', $brand);
        $this->link($ecotone, $pen, 'brand-owner', $brand);
        $this->link($ecotone, $case, 'manufacturer', $boxes);
        $this->link($ecotone, $spring, 'manufacturer', $inkWorks, Validity::between(self::date(self::PUBLISHED_FROM), self::date('2026-12-31T23:59:59+00:00')));

        $manufacturers = $this->queries($ecotone)->partiesOfComponents(new FindPartiesOfComponents($pen, ProductPartyRole::manufacturer(), self::date(self::ASKED_AT)));

        $byComponent = [];
        foreach ($manufacturers as $record) {
            $byComponent[(string) $record->component] = [(string) $record->party, $record->level, (string) $record->assembly];
        }
        self::assertEquals([
            (string) $refill => [(string) $inkWorks, 1, (string) $pen],
            (string) $spring => [(string) $springCo, 1, (string) $pen],
            (string) $barrel => [(string) $plast, 1, (string) $pen],
            (string) $clip => [(string) $metal, 2, (string) $barrel],
        ], $byComponent, 'the pen\'s own brand owner, the clip\'s importer, an ended link, a relationship of another type and an ended composition are left out');
        [$ofClip] = array_values(array_filter($manufacturers, static fn(ComponentPartyRecord $record): bool => $record->component->equals($clip)));
        self::assertSame([$clip->toArray(), $barrel->toArray()], [$ofClip->component->toArray(), $ofClip->assembly->toArray()], 'identifiers as Product published them');
        self::assertCount(5, $this->queries($ecotone)->partiesOfComponents(new FindPartiesOfComponents($pen, at: self::date(self::ASKED_AT))), 'every role');
        self::assertCount(6, $this->queries($ecotone)->partiesOfComponents(new FindPartiesOfComponents($pen, ProductPartyRole::manufacturer(), self::date('2026-12-15T00:00:00+00:00'))), 'the ended link and composition while they held');
        self::assertContainsOnlyInstancesOf(ComponentPartyRecord::class, $manufacturers);
        self::assertSame(1, (int) ProductAttributionDatabase::connection()->fetchOne('SELECT count(*) FROM ' . Compositions::TABLE . ' WHERE assembly = ? AND component = ?', [$pen->value, $case->value]), 'only the composition is recorded');
    }

    #[Test]
    public function the_products_of_a_party_follow_the_validity_of_its_links(): void
    {
        $ecotone = ProductAttributionDatabase::bootstrap();
        ProductAttributionDatabase::knowParty($party = PartyId::random());
        [$older, $newer] = [self::product(), self::product()];
        ProductAttributionDatabase::knowProduct($older, self::PUBLISHED_FROM);
        ProductAttributionDatabase::knowProduct($newer, self::PUBLISHED_FROM);
        $link = $this->link($ecotone, $older, 'manufacturer', $party);
        $this->link($ecotone, $newer, 'manufacturer', $party, Validity::from(self::date('2027-03-01T00:00:00+00:00')));
        $this->link($ecotone, $newer, 'importer', $party);
        $this->links($ecotone)->invalidate(new InvalidateProductPartyLink($link, self::date('2027-02-28T23:59:59+00:00'), self::date(self::AT)));

        $productsAt = fn(string $at, ?ProductPartyRole $role = null): array => array_map(
            static fn(ProductPartyLinkRecord $record): string => $record->role . ' ' . $record->product,
            $this->queries($ecotone)->productsOf(new FindProductsOfParty($party, $role, self::date($at))),
        );

        self::assertEqualsCanonicalizing(['manufacturer ' . $older, 'importer ' . $newer], $productsAt('2027-02-28T23:59:59+00:00'));
        self::assertEqualsCanonicalizing(['manufacturer ' . $newer], $productsAt('2027-03-01T00:00:00+00:00', ProductPartyRole::manufacturer()));
        $rejected = new AddProductPartyLink(ProductPartyLinkId::random(), $newer, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::from(self::date('2027-06-01T00:00:00+00:00')));
        $this->expectException(ProductPartyLinkNotAllowed::class);
        $this->links($ecotone)->add($rejected);
    }

    /** A link is read by its id as it was added, with its validity as it is now; an unknown id finds none. */
    #[Test]
    public function a_link_is_read_by_its_id_with_its_validity_now(): void
    {
        $ecotone = ProductAttributionDatabase::bootstrap();
        ProductAttributionDatabase::knowParty($party = PartyId::random());
        ProductAttributionDatabase::knowProduct($product = self::product(), self::PUBLISHED_FROM);
        $link = $this->link($ecotone, $product, 'brand-owner', $party);
        $this->link($ecotone, $product, 'manufacturer', $party);
        $this->links($ecotone)->invalidate(new InvalidateProductPartyLink($link, self::date('2027-01-31T23:59:59.999999+00:00'), self::date(self::AT)));

        $record = $this->queries($ecotone)->link($link);

        self::assertNotNull($record);
        self::assertTrue($record->linkId->equals($link));
        self::assertSame($product->toArray(), $record->product->toArray());
        self::assertSame('brand-owner', $record->role->name);
        self::assertTrue($record->party->equals($party));
        self::assertEquals(self::date(self::PUBLISHED_FROM), $record->validFrom);
        self::assertEquals(self::date('2027-01-31T23:59:59.999999+00:00'), $record->validTo);
        self::assertNull($this->queries($ecotone)->link(ProductPartyLinkId::random()));
    }

    #[Test]
    public function every_public_event_leaves_through_the_outbox_as_its_schema_describes(): void
    {
        ProductAttributionDatabase::clearChannel(OutboxConfig::CHANNEL);
        $distributedBus = new RecordingDistributedBus();
        $ecotone = ProductAttributionDatabase::bootstrap($distributedBus);
        ProductAttributionDatabase::knowParty($party = PartyId::random());
        ProductAttributionDatabase::knowProduct($product = self::product(), self::PUBLISHED_FROM);
        $link = $this->link($ecotone, $product, 'manufacturer', $party);
        $this->links($ecotone)->invalidate(new InvalidateProductPartyLink($link, self::date('2027-01-31T00:00:00+00:00'), self::date(self::AT)));

        $ecotone->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));

        $names = [];
        foreach ($distributedBus->published as $message) {
            $names[] = $message['routingKey'];
            JsonSchemaContract::assertMatches(ContractTest::PUBLIC_EVENTS . $message['routingKey'] . '.json', json_decode($message['payload'], true, flags: \JSON_THROW_ON_ERROR));
        }
        self::assertCount(\count(iterator_to_array(ContractTest::schema_provider())), array_unique($names), 'every kind of public event travelled');
    }

    private function receiveRegistration(FlowTestSupport $ecotone, PartyId $party, string $eventId, int $version = 1): void
    {
        $name = RegisteredParty::ORGANIZATION_REGISTERED;
        $example = JsonSchemaContract::examples(self::PARTY_SCHEMAS . $name . '.json')[0];
        $ecotone->publishEventWithRoutingKey($name, ['id' => (string) $party, 'version' => $version] + $example, metadata: [MessageHeaders::PUBLIC_EVENT_ID => $eventId]);
    }

    /** @param array<string, mixed> $fields over the first example of the event's schema, which the result must match */
    private function receiveProductEvent(FlowTestSupport $ecotone, string $name, array $fields): void
    {
        $schema = self::PRODUCT_SCHEMAS . $name . '.json';
        $payload = $fields + JsonSchemaContract::examples($schema)[0];
        JsonSchemaContract::assertMatches($schema, $payload);
        $ecotone->publishEventWithRoutingKey($name, $payload, metadata: [MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString()]);
    }

    private function compose(FlowTestSupport $ecotone, ProductId $assembly, ProductId $component, string $type = 'CONSISTS_OF', ?string $id = null): void
    {
        $this->receiveProductEvent($ecotone, CompositionRelationship::ADDED, [
            'id' => $id ?? Uuid::uuid4()->toString(),
            'from' => $assembly->toArray(),
            'type' => $type,
            'to' => $component->toArray(),
            'symmetric' => $type === 'COMPATIBLE_WITH',
            'quantity' => $type === 'CONSISTS_OF' ? ['amount' => '1', 'unit' => ['symbol' => 'pcs', 'name' => 'pieces']] : null,
            'validFrom' => '2026-12-01T00:00:00.000000+00:00',
            'validTo' => null,
        ]);
    }

    private function link(FlowTestSupport $ecotone, ProductId $product, string $role, PartyId $party, ?Validity $validity = null): ProductPartyLinkId
    {
        $id = ProductPartyLinkId::random();
        $this->links($ecotone)->add(new AddProductPartyLink($id, $product, ProductPartyRole::of($role), $party, self::date(self::AT), $validity ?? Validity::from(self::date(self::PUBLISHED_FROM))));

        return $id;
    }

    private function links(FlowTestSupport $ecotone): ProductPartyLinkGateway
    {
        return $ecotone->getGateway(ProductPartyLinkGateway::class);
    }

    private function queries(FlowTestSupport $ecotone): ProductAttributionQueriesGateway
    {
        return $ecotone->getGateway(ProductAttributionQueriesGateway::class);
    }

    private static function product(): ProductId
    {
        return ProductId::of(ProductId::UUID, Uuid::uuid4()->toString());
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
