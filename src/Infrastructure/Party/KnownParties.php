<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Party;

use ArchIM\Messaging\MessageHeaders;
use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\ProductAttribution\Infrastructure\Converter\StoredValues;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\ReadModelConnection;
use Doctrine\DBAL\Connection;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Deduplicated;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\Attribute\EventHandler;
use Interop\Queue\ConnectionFactory;

/**
 * Product attribution's own record of the parties Party registered, fed by Party's public events (ADR 0021); the
 * defining policies of product–party links read it (`DbalProductPartyLinkGraph`). Party is another deployment: the
 * events arrive over the Distributed Bus, are deduplicated by their public id and handled on the
 * `product_attribution.party_events` DBAL channel, so a failure here neither blocks other consumers nor loses the event.
 * The table is created by the module's migration.
 *
 * Idempotent on `(id, version)` as public-events.md requires: a registration is the only event of a party Product
 * attribution consumes, the fact of its creation, so the first record wins (`ON CONFLICT DO NOTHING`) and no version
 * is compared.
 * A second consumed event (the removal of a party, once Party publishes it) may arrive before the registration and
 * needs a record of its own with its version (a tombstone), not only `ON CONFLICT`.
 *
 * Only parties registered after Product attribution's queue is bound to Party's events arrive live: an event nobody
 * subscribes to is dropped (outbox.md). Parties registered earlier arrive when Party re-publishes its registrations to
 * Product attribution, through the same handlers (ADR 0010).
 */
final readonly class KnownParties
{
    public const string TABLE = 'product_attribution_known_parties';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'product_attribution.party.person_registered')]
    #[Asynchronous(ProductAttributionConfig::PARTY_EVENTS)]
    #[EventHandler(listenTo: RegisteredParty::PERSON_REGISTERED, endpointId: 'product_attribution.party.person_registered')]
    public function whenPersonRegistered(array $payload): void
    {
        $this->record(RegisteredParty::fromPayload(RegisteredParty::PERSON_REGISTERED, $payload));
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'product_attribution.party.organization_registered')]
    #[Asynchronous(ProductAttributionConfig::PARTY_EVENTS)]
    #[EventHandler(listenTo: RegisteredParty::ORGANIZATION_REGISTERED, endpointId: 'product_attribution.party.organization_registered')]
    public function whenOrganizationRegistered(array $payload): void
    {
        $this->record(RegisteredParty::fromPayload(RegisteredParty::ORGANIZATION_REGISTERED, $payload));
    }

    /**
     * The table; idempotent. Run by the module's migration: the link policies read it before the first party arrives.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                party_id UUID PRIMARY KEY,
                kind TEXT NOT NULL,
                version INTEGER NOT NULL,
                registered_at TIMESTAMPTZ NOT NULL
            )',
        ];
    }

    private function record(RegisteredParty $party): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (party_id, kind, version, registered_at) VALUES (:party, :kind, :version, :registeredAt)
             ON CONFLICT (party_id) DO NOTHING',
            ['party' => (string) $party->party, 'kind' => $party->kind, 'version' => $party->version, 'registeredAt' => StoredValues::date($party->registeredAt)],
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
