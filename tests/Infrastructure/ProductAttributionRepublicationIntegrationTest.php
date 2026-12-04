<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Contract\Product\ProductContract;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Republication\RepublicationGateway;
use ArchIM\Messaging\Republication\RepublishedPublicEventReceiver;
use ArchIM\Messaging\Republication\RepublishPublicEvents;
use ArchIM\ProductAttribution\Event\ProductPartyLinkAdded;
use ArchIM\ProductAttribution\Event\ProductPartyLinkInvalidated;
use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\ProductAttribution\Infrastructure\Party\KnownParties;
use ArchIM\ProductAttribution\Infrastructure\Party\RegisteredParty;
use ArchIM\ProductAttribution\Infrastructure\Product\KnownProducts;
use ArchIM\ProductAttribution\Infrastructure\Product\PublishedProductVersion;
use ArchIM\ProductAttribution\ProductPartyLink;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\Command\AddProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\Command\InvalidateProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkGateway;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use ArchIM\ProductAttribution\PublishedLanguage\RepublishablePublicEvents;
use ArchIM\Testing\JsonSchemaContract;
use ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * ADR 0010 for Product attribution on real PostgreSQL, from both sides: its history comes out with the payloads and
 * ids of its live publication, addressed to the consumer (Catalog); Party's registrations and Product's publications
 * re-published to it reach its records through the handlers of live events, deduplicated as they are. Sending over
 * RabbitMQ is covered by Messaging's `RepublicationIntegrationTest`.
 */
#[Group('integration')]
final class ProductAttributionRepublicationIntegrationTest extends TestCase
{
    private const string AT = '2026-11-10T09:00:00+00:00';
    private const string PUBLISHED_FROM = '2026-12-01T00:00:00+00:00';

    protected function setUp(): void
    {
        ProductAttributionDatabase::requireDatabase($this);
        ProductAttributionDatabase::clearChannel(OutboxConfig::CHANNEL);
        ProductAttributionDatabase::clearChannel(OutboxConfig::REPUBLICATION);
    }

    protected function tearDown(): void
    {
        ProductAttributionDatabase::clearChannel(OutboxConfig::REPUBLICATION);
    }

    #[Test]
    public function the_history_of_links_comes_out_as_it_was_published(): void
    {
        $ecotone = ProductAttributionDatabase::bootstrap();
        $refill = ProductId::of(ProductId::UUID, Uuid::uuid4()->toString());
        ProductAttributionDatabase::knowProduct($refill, self::PUBLISHED_FROM);
        ProductAttributionDatabase::knowParty($party = PartyId::random());
        $link = ProductPartyLinkId::random();
        $links = $ecotone->getGateway(ProductPartyLinkGateway::class);
        $links->add(new AddProductPartyLink($link, $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::from(self::date(self::PUBLISHED_FROM))));
        $links->invalidate(new InvalidateProductPartyLink($link, self::date('2027-06-30T23:59:59+00:00'), self::date(self::AT)));
        $live = $this->of((string) $link, ProductAttributionDatabase::waitingIn(OutboxConfig::CHANNEL));

        $ecotone->getGateway(RepublicationGateway::class)->republish(new RepublishPublicEvents('catalog', RepublishablePublicEvents::PUBLIC_EVENTS));
        $republished = $this->of((string) $link, ProductAttributionDatabase::waitingIn(OutboxConfig::REPUBLICATION));

        self::assertSame(['public.product_attribution.product_party_link_added', 'public.product_attribution.product_party_link_invalidated'], array_column($live, 'name'));
        self::assertSame(['catalog'], array_values(array_unique(array_column($republished, 'consumer'))), 'addressed to the consumer');
        self::assertSame(self::byEventId($live), self::byEventId($republished), 'the live publication, by event id, payload and moment of the fact');
        self::assertSame([ProductPartyLinkAdded::NAME, ProductPartyLinkInvalidated::NAME], ProductAttributionDatabase::storedEventNames(ProductPartyLink::STREAM, (string) $link), 'stored under their names, never their classes');
    }

    #[Test]
    public function a_party_registration_re_published_to_the_module_becomes_known_once(): void
    {
        $ecotone = ProductAttributionDatabase::bootstrap();
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PARTY_EVENTS);
        $party = PartyId::random();
        $eventId = Uuid::uuid4()->toString();
        $payload = static fn(PartyId $party): array => ['id' => (string) $party, 'version' => 1] + JsonSchemaContract::examples(PartyContract::PUBLIC_EVENTS . RegisteredParty::ORGANIZATION_REGISTERED . '.json')[0];

        $this->receiveRepublished($ecotone, 'party', RegisteredParty::ORGANIZATION_REGISTERED, $payload($party), $eventId);
        $this->receiveRepublished($ecotone, 'party', RegisteredParty::ORGANIZATION_REGISTERED, $payload($redelivered = PartyId::random()), $eventId);
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PARTY_EVENTS);

        self::assertSame(
            ['kind' => 'organization', 'version' => 1],
            ProductAttributionDatabase::connection()->fetchAssociative('SELECT kind, version FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $party]),
        );
        self::assertFalse(
            ProductAttributionDatabase::connection()->fetchOne('SELECT 1 FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $redelivered]),
            'deduplicated by its public id, as a live event',
        );
    }

    #[Test]
    public function a_product_publication_re_published_to_the_module_becomes_known(): void
    {
        $ecotone = ProductAttributionDatabase::bootstrap();
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PRODUCT_EVENTS);
        $product = 'pen-' . Uuid::uuid4()->toString();
        $name = PublishedProductVersion::PRODUCT_TYPE;

        $this->receiveRepublished($ecotone, 'product', $name, ['id' => $product] + JsonSchemaContract::examples(ProductContract::PUBLIC_EVENTS . $name . '.json')[0], Uuid::uuid4()->toString());
        ProductAttributionDatabase::drain($ecotone, ProductAttributionConfig::PRODUCT_EVENTS);

        self::assertSame(
            '2026-12-01 00:00:00+00',
            ProductAttributionDatabase::connection()->fetchOne("SELECT published_from AT TIME ZONE 'UTC' || '+00' FROM " . KnownProducts::TABLE . ' WHERE product_id = ?', [$product]),
        );
    }

    /**
     * As `RepublishedPublicEventReceiver` gets it from the owner's deployment: the JSON payload and the public headers.
     *
     * @param array<string, mixed> $payload
     */
    private function receiveRepublished(FlowTestSupport $ecotone, string $owner, string $name, array $payload, string $eventId): void
    {
        $ecotone->sendCommandWithRoutingKey(
            RepublishedPublicEventReceiver::RECEIVE,
            json_encode($payload, \JSON_THROW_ON_ERROR),
            'application/json',
            metadata: [
                MessageHeaders::PUBLIC_EVENT_ID => $eventId,
                MessageHeaders::PUBLIC_EVENT_OWNER => $owner,
                MessageHeaders::PUBLIC_EVENT_NAME => $name,
                MessageHeaders::PUBLIC_EVENT_OCCURRED_AT => time(),
            ],
        );
    }

    /**
     * @param list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}> $messages
     *
     * @return list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}>
     */
    private function of(string $id, array $messages): array
    {
        return array_values(array_filter($messages, static fn(array $message): bool => $message['payload']['id'] === $id));
    }

    /**
     * @param list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}> $messages
     *
     * @return array<string, array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>}>
     */
    private static function byEventId(array $messages): array
    {
        $byId = [];
        foreach ($messages as $message) {
            unset($message['consumer']);
            $byId[$message['eventId']] = $message;
        }
        ksort($byId);

        return $byId;
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
