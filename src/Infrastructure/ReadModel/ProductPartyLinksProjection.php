<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\ReadModel;

use ArchIM\ProductAttribution\Event\ProductPartyLinkAdded;
use ArchIM\ProductAttribution\Event\ProductPartyLinkInvalidated;
use ArchIM\ProductAttribution\Infrastructure\Converter\StoredValues;
use ArchIM\ProductAttribution\ProductPartyLink;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * Product–party links, from the `product_attribution_link` stream: one row per link with its validity (both ends
 * inclusive, null is open); an invalidated link keeps its row with the shortened validity. Synchronous: kept in the
 * command's transaction, and read by the defining policies (`DbalProductPartyLinkGraph`) of the next command and by the
 * queries.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(ProductPartyLink::class)]
final readonly class ProductPartyLinksProjection
{
    public const string NAME = 'product_attribution_links';
    public const string TABLE = 'product_attribution_links';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[ProjectionInitialization]
    public function initialize(): void
    {
        foreach (self::schemaSql() as $statement) {
            $this->connection()->executeStatement($statement);
        }
    }

    #[ProjectionReset]
    public function reset(): void
    {
        $this->connection()->executeStatement('DELETE FROM ' . self::TABLE);
    }

    #[ProjectionDelete]
    public function delete(): void
    {
        $this->connection()->executeStatement('DROP TABLE IF EXISTS ' . self::TABLE);
    }

    #[EventHandler]
    public function whenProductPartyLinkAdded(ProductPartyLinkAdded $event): void
    {
        $validity = StoredValues::validity($event->validity);
        $this->connection()->insert(self::TABLE, [
            'link_id' => (string) $event->linkId,
            'product_id' => $event->product->value,
            'product_id_type' => $event->product->type,
            'role' => $event->role->name,
            'party_id' => (string) $event->party,
            'valid_from' => $validity['validFrom'],
            'valid_to' => $validity['validTo'],
            'added_at' => StoredValues::date($event->addedAt),
        ]);
    }

    #[EventHandler]
    public function whenProductPartyLinkInvalidated(ProductPartyLinkInvalidated $event): void
    {
        $this->connection()->update(self::TABLE, ['valid_to' => StoredValues::date($event->validTo)], ['link_id' => (string) $event->linkId]);
    }

    /**
     * The table and its indexes; idempotent. Also run by the module's migration: the defining policies read the table
     * before the first link is projected.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                link_id UUID PRIMARY KEY,
                product_id TEXT NOT NULL,
                product_id_type TEXT NOT NULL,
                role TEXT NOT NULL,
                party_id UUID NOT NULL,
                valid_from TIMESTAMPTZ,
                valid_to TIMESTAMPTZ,
                added_at TIMESTAMPTZ NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_product ON ' . self::TABLE . ' (product_id, role)',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_party ON ' . self::TABLE . ' (party_id, role)',
        ];
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
