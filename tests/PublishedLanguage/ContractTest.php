<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\PublishedLanguage;

use ArchIM\Contract\ProductAttribution\ProductAttributionContract;
use ArchIM\Messaging\PublicEvent as PublicEventContract;
use ArchIM\Messaging\PublicEventPayload;
use ArchIM\ProductAttribution\Fixtures\CatalogStandIn;
use ArchIM\ProductAttribution\Fixtures\InMemoryProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProductAttributionTestSupport;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\Command\AddProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\Command\InvalidateProductPartyLink;
use ArchIM\Testing\JsonSchemaContract;
use ArchIM\Validity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The JSON contracts of Product attribution's public events, from both sides: what it publishes matches its schemas,
 * every example is accepted, and a consumer in another deployment follows the parties behind products from the
 * examples and from what Product attribution publishes.
 */
final class ContractTest extends TestCase
{
    public const string PUBLIC_EVENTS = ProductAttributionContract::PUBLIC_EVENTS;

    private const string DEFINITIONS = 'product_attribution.definitions.json';

    /** @return iterable<string, array{string}> */
    public static function schema_provider(): iterable
    {
        foreach (glob(self::PUBLIC_EVENTS . 'public.*.json') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[Test]
    #[DataProvider('schema_provider')]
    public function every_example_of_a_schema_matches_it(string $schemaFile): void
    {
        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            JsonSchemaContract::assertMatches($schemaFile, $example);
        }
    }

    #[Test]
    public function every_public_event_has_a_schema_named_after_it_and_no_schema_is_left_over(): void
    {
        $names = [];
        foreach (glob(__DIR__ . '/../../src/PublishedLanguage/PublicEvent/*.php') ?: [] as $file) {
            /** @var class-string<PublicEventContract> $class */
            $class = __NAMESPACE__ . '\\PublicEvent\\' . basename($file, '.php');
            $names[] = $class::publicName() . '.json';
        }
        $schemas = array_map(basename(...), glob(self::PUBLIC_EVENTS . 'public.*.json') ?: []);
        sort($names);
        sort($schemas);

        self::assertNotSame([], $names);
        self::assertSame($schemas, $names);
    }

    /** A new public event is re-publishable to a consumer deployed later (ADR 0010) unless it starts work elsewhere. */
    #[Test]
    public function every_public_event_with_a_schema_can_be_re_published(): void
    {
        $schemas = array_map(static fn(string $file): string => basename($file, '.json'), glob(self::PUBLIC_EVENTS . 'public.*.json') ?: []);

        self::assertEqualsCanonicalizing($schemas, RepublishablePublicEvents::PUBLIC_EVENTS);
    }

    #[Test]
    public function the_public_events_product_attribution_publishes_match_their_schemas_and_a_consumer_follows_them(): void
    {
        $graph = new InMemoryProductPartyLinkGraph();
        $graph->know($inkWorks = PartyId::random(), $penCo = PartyId::random());
        $refill = ProductId::text('refill-r7');
        $pen = ProductId::of(ProductId::UUID, '0b9e6a52-3c1d-4e8f-a7b6-5d4c3b2a1f0e');
        foreach ([$refill, $pen] as $product) {
            $graph->publish($product, new \DateTimeImmutable('2026-12-01T00:00:00+00:00'));
        }
        $ecotone = ProductAttributionTestSupport::bootstrap(graph: $graph);
        $links = ProductAttributionTestSupport::links($ecotone);
        $refillMaker = ProductPartyLinkId::random();
        $links->add(new AddProductPartyLink($refillMaker, $refill, ProductPartyRole::manufacturer(), $inkWorks, new \DateTimeImmutable('2026-11-05T09:00:00+00:00'), Validity::from(new \DateTimeImmutable('2026-12-01T00:00:00+00:00'))));
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $pen, ProductPartyRole::of(ProductPartyRole::BRAND_OWNER), $penCo, new \DateTimeImmutable('2026-11-05T09:00:00+00:00')));
        $links->invalidate(new InvalidateProductPartyLink($refillMaker, new \DateTimeImmutable('2027-06-30T23:59:59+00:00'), new \DateTimeImmutable('2026-11-06T09:00:00+00:00')));
        $catalog = new CatalogStandIn();

        $published = 0;
        foreach (array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract) as $event) {
            $payload = self::asTransmitted(PublicEventPayload::toJson($event));
            JsonSchemaContract::assertMatches(self::PUBLIC_EVENTS . $event::publicName() . '.json', $payload);
            $catalog->receive($event::publicName(), $payload);
            ++$published;
        }

        self::assertSame(3, $published);
        self::assertSame([(string) $inkWorks], $catalog->partiesOf('refill-r7', 'manufacturer', new \DateTimeImmutable('2027-06-30T00:00:00+00:00')));
        self::assertSame([], $catalog->partiesOf('refill-r7', 'manufacturer', new \DateTimeImmutable('2027-07-01T00:00:00+00:00')), 'invalidated');
        self::assertSame([(string) $penCo], $catalog->partiesOf($pen->value, 'brand-owner', new \DateTimeImmutable('2030-01-01T00:00:00+00:00')));
    }

    #[Test]
    #[DataProvider('schema_provider')]
    public function a_consumer_in_another_deployment_reads_every_example(string $schemaFile): void
    {
        $catalog = new CatalogStandIn();

        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            $catalog->receive(basename($schemaFile, '.json'), $example);
        }

        self::assertNotSame([], $catalog->partyLinks);
    }

    #[Test]
    public function schemas_reject_what_a_consumer_could_not_read(): void
    {
        $link = self::PUBLIC_EVENTS . 'public.product_attribution.product_party_link_added.json';
        [$manufacturer] = JsonSchemaContract::examples($link);
        JsonSchemaContract::assertRejects($link, ['role' => 'Brand Owner'] + $manufacturer);
        JsonSchemaContract::assertRejects($link, ['party' => 'ink-works'] + $manufacturer);
        JsonSchemaContract::assertRejects($link, ['product' => ['type' => 'UUID', 'value' => 'refill-r7']] + $manufacturer);
        JsonSchemaContract::assertRejects($link, ['product' => 'refill-r7'] + $manufacturer);
        $withoutParty = $manufacturer;
        unset($withoutParty['party']);
        JsonSchemaContract::assertRejects($link, $withoutParty);
        self::assertFileExists(self::PUBLIC_EVENTS . self::DEFINITIONS);
    }

    /** @return array<string, mixed> */
    private static function asTransmitted(string $json): array
    {
        return json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
    }
}
