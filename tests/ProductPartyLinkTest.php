<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution;

use ArchIM\ProductAttribution\Event\ProductPartyLinkAdded;
use ArchIM\ProductAttribution\Event\ProductPartyLinkInvalidated;
use ArchIM\ProductAttribution\Fixtures\InMemoryProductPartyLinkGraph;
use ArchIM\ProductAttribution\Policy\LimitOfPartiesInRole;
use ArchIM\ProductAttribution\Policy\ProductPartyLinkPolicies;
use ArchIM\ProductAttribution\Policy\RoleVocabulary;
use ArchIM\ProductAttribution\PublishedLanguage\Command\AddProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\Command\InvalidateProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\Exception\ProductPartyLinkNotAllowed;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use ArchIM\ProductAttribution\PublishedLanguage\PublicEvent\ProductPartyLinkAdded as PublicProductPartyLinkAdded;
use ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class ProductPartyLinkTest extends TestCase
{
    private const string AT = '2026-11-10T09:00:00+00:00';
    private const string PUBLISHED_FROM = '2026-12-01T00:00:00+00:00';

    #[Test]
    public function should_link_a_known_party_to_a_published_product_and_publish_it(): void
    {
        $graph = new InMemoryProductPartyLinkGraph();
        $graph->know($inkWorks = PartyId::random());
        $graph->publish($refill = ProductId::text('refill-r7'), self::date(self::PUBLISHED_FROM));
        $ecotone = ProductAttributionTestSupport::bootstrap(graph: $graph);
        $id = ProductPartyLinkId::random();

        ProductAttributionTestSupport::links($ecotone)->add(new AddProductPartyLink($id, $refill, ProductPartyRole::manufacturer(), $inkWorks, self::date(self::AT), Validity::from(self::date(self::PUBLISHED_FROM))));

        $recorded = $ecotone->getRecordedEvents();
        self::assertEquals(
            [new ProductPartyLinkAdded($id, $refill, ProductPartyRole::manufacturer(), $inkWorks, Validity::from(self::date(self::PUBLISHED_FROM)), self::date(self::AT))],
            self::ofClass($recorded, ProductPartyLinkAdded::class),
        );
        $published = self::ofClass($recorded, PublicProductPartyLinkAdded::class)[0];
        self::assertSame([(string) $id, ['type' => 'TEXT', 'value' => 'refill-r7'], 'manufacturer', (string) $inkWorks, null], [$published->id, $published->product, $published->role, $published->party, $published->validTo]);
        self::assertEquals(self::date(self::PUBLISHED_FROM), $published->validFrom);
    }

    #[Test]
    public function should_reject_a_party_product_attribution_does_not_know_yet(): void
    {
        $graph = new InMemoryProductPartyLinkGraph();
        $graph->publish($refill = ProductId::text('refill-r7'), self::date(self::PUBLISHED_FROM));
        $ecotone = ProductAttributionTestSupport::bootstrap(graph: $graph);
        $unknown = PartyId::random();

        $this->expectException(ProductPartyLinkNotAllowed::class);
        $this->expectExceptionMessage(\sprintf('Party %s is not known', $unknown));
        ProductAttributionTestSupport::links($ecotone)->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $unknown, self::date(self::AT)));
    }

    #[Test]
    public function should_not_check_the_role_against_the_roles_of_the_party(): void
    {
        $graph = new InMemoryProductPartyLinkGraph();
        $graph->know($party = PartyId::random());
        $graph->publish($refill = ProductId::text('refill-r7'), self::date(self::PUBLISHED_FROM));
        $ecotone = ProductAttributionTestSupport::bootstrap(graph: $graph);

        ProductAttributionTestSupport::links($ecotone)->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::of('responsible-person'), $party, self::date(self::AT)));

        self::assertCount(1, self::recorded($ecotone, ProductPartyLinkAdded::class), 'any role of the vocabulary, whatever roles the party plays in Party');
    }

    #[Test]
    public function should_reject_a_link_to_a_product_not_published_during_it(): void
    {
        $graph = new InMemoryProductPartyLinkGraph();
        $graph->know($party = PartyId::random());
        $graph->publish($pen = ProductId::text('pen-p100'), self::date(self::PUBLISHED_FROM));
        $graph->withdraw($pen, self::date('2027-01-01T00:00:00+00:00'));
        $ecotone = ProductAttributionTestSupport::bootstrap(graph: $graph);
        $links = ProductAttributionTestSupport::links($ecotone);
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $pen, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::between(self::date('2026-12-15T00:00:00+00:00'), self::date('2027-02-01T00:00:00+00:00'))));

        foreach ([[ProductId::text('drafted-only'), Validity::always()], [$pen, Validity::from(self::date('2027-01-01T00:00:00+00:00'))], [$pen, Validity::between(self::date('2026-01-01T00:00:00+00:00'), self::date('2026-11-30T23:59:59+00:00'))]] as [$product, $validity]) {
            try {
                $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $product, ProductPartyRole::of('importer'), $party, self::date(self::AT), $validity));
                self::fail('Rejected: ' . $product);
            } catch (ProductPartyLinkNotAllowed $exception) {
                self::assertStringContainsString('has no definition published during the link', $exception->getMessage());
            }
        }
    }

    #[Test]
    public function should_not_link_the_same_party_in_the_same_role_twice_for_overlapping_periods(): void
    {
        $graph = new InMemoryProductPartyLinkGraph();
        $graph->know($party = PartyId::random());
        $graph->publish($refill = ProductId::text('refill-r7'), self::date(self::PUBLISHED_FROM));
        $ecotone = ProductAttributionTestSupport::bootstrap(graph: $graph);
        $links = ProductAttributionTestSupport::links($ecotone);
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::between(self::date('2026-12-01T00:00:00+00:00'), self::date('2027-06-30T23:59:59+00:00'))));
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::of('importer'), $party, self::date(self::AT)));
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::from(self::date('2027-07-01T00:00:00+00:00'))));

        $this->expectException(ProductPartyLinkNotAllowed::class);
        $this->expectExceptionMessage('already the manufacturer');
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::between(self::date('2027-06-30T00:00:00+00:00'), self::date('2027-06-30T12:00:00+00:00'))));
    }

    #[Test]
    public function should_apply_the_customer_rules_next_to_the_defaults(): void
    {
        $graph = new InMemoryProductPartyLinkGraph();
        $graph->know($first = PartyId::random(), $second = PartyId::random());
        $graph->publish($pen = ProductId::text('pen-p100'), self::date(self::PUBLISHED_FROM));
        $ecotone = ProductAttributionTestSupport::bootstrap(
            policy: ProductPartyLinkPolicies::defaults(
                new RoleVocabulary(ProductPartyRole::manufacturer(), ProductPartyRole::of(ProductPartyRole::BRAND_OWNER)),
                new LimitOfPartiesInRole(ProductPartyRole::of(ProductPartyRole::BRAND_OWNER), 1),
            ),
            graph: $graph,
        );
        $links = ProductAttributionTestSupport::links($ecotone);
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $pen, ProductPartyRole::of('brand-owner'), $first, self::date(self::AT)));
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $pen, ProductPartyRole::manufacturer(), $first, self::date(self::AT)));
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $pen, ProductPartyRole::manufacturer(), $second, self::date(self::AT)));

        foreach ([['importer', 'not in the vocabulary'], ['brand-owner', 'already has 1 brand-owner']] as [$role, $reason]) {
            try {
                $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $pen, ProductPartyRole::of($role), $second, self::date(self::AT)));
                self::fail('Rejected: ' . $reason);
            } catch (ProductPartyLinkNotAllowed $exception) {
                self::assertStringContainsString($reason, $exception->getMessage());
            }
        }
    }

    #[Test]
    public function should_only_shorten_a_link_when_invalidating_it(): void
    {
        $graph = new InMemoryProductPartyLinkGraph();
        $graph->know($party = PartyId::random());
        $graph->publish($refill = ProductId::text('refill-r7'), self::date(self::PUBLISHED_FROM));
        $ecotone = ProductAttributionTestSupport::bootstrap(graph: $graph);
        $id = ProductPartyLinkId::random();
        $links = ProductAttributionTestSupport::links($ecotone);
        $links->add(new AddProductPartyLink($id, $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::between(self::date(self::PUBLISHED_FROM), self::date('2027-12-31T23:59:59+00:00'))));

        $links->invalidate(new InvalidateProductPartyLink($id, self::date('2027-06-30T23:59:59+00:00'), self::date(self::AT)));
        $links->invalidate(new InvalidateProductPartyLink($id, self::date('2027-09-30T23:59:59+00:00'), self::date(self::AT)));
        $links->invalidate(new InvalidateProductPartyLink($id, self::date('2026-01-01T00:00:00+00:00'), self::date(self::AT)));

        self::assertEquals(
            [new ProductPartyLinkInvalidated($id, $refill, ProductPartyRole::manufacturer(), $party, self::date('2027-06-30T23:59:59+00:00'), self::date(self::AT))],
            self::recorded($ecotone, ProductPartyLinkInvalidated::class),
            'a later end or one before the start changes nothing',
        );
    }

    #[Test]
    public function should_accept_only_lower_case_role_names_with_hyphens(): void
    {
        self::assertSame('brand-owner', ProductPartyRole::of('brand-owner')->name);

        foreach (['Manufacturer', 'brand owner', '-importer', 'importer-', ''] as $bad) {
            try {
                ProductPartyRole::of($bad);
                self::fail('Rejected: "' . $bad . '"');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function should_identify_a_product_as_product_does(): void
    {
        $uuid = Uuid::uuid4()->toString();

        self::assertSame(['type' => 'UUID', 'value' => $uuid], ProductId::fromArray(['type' => 'UUID', 'value' => $uuid])->toArray());
        self::assertTrue(ProductId::text($uuid)->equals(ProductId::of(ProductId::UUID, $uuid)), 'the same product whatever the type, as Product\'s events give only the value as `id`');
        self::assertSame($uuid, ProductId::of(ProductId::UUID, strtoupper($uuid))->value, 'a UUID in lower case, as Product publishes it');
        self::assertSame('Pen-P100', ProductId::text('Pen-P100')->value, 'a text as it is given');
        foreach ([['PART', 'pen'], ['TEXT', ''], ['UUID', 'pen-p100']] as [$type, $value]) {
            try {
                ProductId::of($type, $value);
                self::fail(\sprintf('Rejected: %s "%s"', $type, $value));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function recorded(FlowTestSupport $ecotone, string $class): array
    {
        return self::ofClass($ecotone->getRecordedEvents(), $class);
    }

    /**
     * @template T of object
     *
     * @param list<object>    $events
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function ofClass(array $events, string $class): array
    {
        return array_values(array_filter($events, static fn(object $event): bool => $event instanceof $class));
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }

    #[Test]
    public function should_invalidate_a_link_from_its_first_instant_but_not_at_its_last(): void
    {
        $graph = new InMemoryProductPartyLinkGraph();
        $graph->know($party = PartyId::random());
        $graph->publish($refill = ProductId::text('refill-r7'), self::date(self::PUBLISHED_FROM));
        $ecotone = ProductAttributionTestSupport::bootstrap(graph: $graph);
        $links = ProductAttributionTestSupport::links($ecotone);
        $validity = Validity::between(self::date(self::PUBLISHED_FROM), self::date('2027-12-31T23:59:59+00:00'));
        $links->add(new AddProductPartyLink($atEnd = ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT), $validity));
        $links->add(new AddProductPartyLink($atStart = ProductPartyLinkId::random(), $refill, ProductPartyRole::of(ProductPartyRole::IMPORTER), $party, self::date(self::AT), $validity));

        $links->invalidate(new InvalidateProductPartyLink($atEnd, self::date('2027-12-31T23:59:59+00:00'), self::date(self::AT)));
        $links->invalidate(new InvalidateProductPartyLink($atStart, self::date(self::PUBLISHED_FROM), self::date(self::AT)));

        self::assertEquals(
            [new ProductPartyLinkInvalidated($atStart, $refill, ProductPartyRole::of(ProductPartyRole::IMPORTER), $party, self::date(self::PUBLISHED_FROM), self::date(self::AT))],
            self::recorded($ecotone, ProductPartyLinkInvalidated::class),
            'the end it already has changes nothing; its start leaves a link of one instant',
        );
    }

    #[Test]
    public function should_limit_a_role_name_to_64_characters(): void
    {
        self::assertSame(64, \strlen(ProductPartyRole::of(str_repeat('a', 64))->name));

        $this->expectExceptionMessage('A product–party role has at most 64 characters');
        ProductPartyRole::of(str_repeat('a', 65));
    }

    #[Test]
    public function should_take_a_limit_of_one(): void
    {
        self::assertNull(new LimitOfPartiesInRole(ProductPartyRole::manufacturer(), 1)->violationOf(
            new ProposedProductPartyLink(ProductId::text('pen-p100'), ProductPartyRole::manufacturer(), PartyId::random(), Validity::always()),
            new InMemoryProductPartyLinkGraph(),
        ));
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function malformed_rules_provider(): iterable
    {
        yield 'no roles' => [static fn() => new RoleVocabulary(), 'A role vocabulary needs at least one role'];
        yield 'limit of zero' => [static fn() => new LimitOfPartiesInRole(ProductPartyRole::manufacturer(), 0), 'The limit must be at least 1'];
    }

    /** @param \Closure(): mixed $make */
    #[Test]
    #[DataProvider('malformed_rules_provider')]
    public function should_configure_the_customer_rules_with_at_least_one_role_and_a_limit_of_one(\Closure $make, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        $make();
    }

}
