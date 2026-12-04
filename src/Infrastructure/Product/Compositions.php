<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Product;

use ArchIM\Messaging\MessageHeaders;
use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\ReadModelConnection;
use Doctrine\DBAL\Connection;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Deduplicated;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\Attribute\EventHandler;
use Interop\Queue\ConnectionFactory;

/**
 * Product attribution's own record of the composition of products (`CONSISTS_OF` relationships), fed by Product's
 * public events on `product_attribution.product_events` (Distributed Bus, deduplicated by public id): one row per
 * relationship with its assembly, component and validity, read when listing the parties of an assembly's components
 * (`DbalProductAttributionQueries`). Relationships of other types are not recorded.
 *
 * Idempotent and independent of the order of delivery: each row keeps the version of the last fact applied, and a fact
 * older than it changes nothing. An invalidation arriving before the addition records the end of the validity in a row
 * not yet `added`, which the queries skip; the addition then fills in what it carries and keeps the later end.
 * Relationships added before Product attribution was deployed arrive when Product re-publishes its history (ADR 0010).
 */
final readonly class Compositions
{
    public const string TABLE = 'product_attribution_compositions';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'product_attribution.product.relationship_added')]
    #[Asynchronous(ProductAttributionConfig::PRODUCT_EVENTS)]
    #[EventHandler(listenTo: CompositionRelationship::ADDED, endpointId: 'product_attribution.product.relationship_added')]
    public function whenRelationshipAdded(array $payload): void
    {
        $relationship = CompositionRelationship::fromPayload(CompositionRelationship::ADDED, $payload);
        if (!$relationship->isComposition()) {
            return;
        }
        $this->connection()->executeStatement(
            'INSERT INTO ' . self::TABLE . ' AS c (relationship_id, assembly, assembly_type, component, component_type, valid_from, valid_to, version, added)
             VALUES (:id, :assembly, :assemblyType, :component, :componentType, :validFrom, :validTo, :version, true)
             ON CONFLICT (relationship_id) DO UPDATE SET valid_from = EXCLUDED.valid_from, added = true,
                valid_to = CASE WHEN c.version > EXCLUDED.version THEN c.valid_to ELSE EXCLUDED.valid_to END,
                version = GREATEST(c.version, EXCLUDED.version)',
            [...self::row($relationship), 'validFrom' => $relationship->validFrom],
        );
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'product_attribution.product.relationship_invalidated')]
    #[Asynchronous(ProductAttributionConfig::PRODUCT_EVENTS)]
    #[EventHandler(listenTo: CompositionRelationship::INVALIDATED, endpointId: 'product_attribution.product.relationship_invalidated')]
    public function whenRelationshipInvalidated(array $payload): void
    {
        $relationship = CompositionRelationship::fromPayload(CompositionRelationship::INVALIDATED, $payload);
        if (!$relationship->isComposition()) {
            return;
        }
        $this->connection()->executeStatement(
            'INSERT INTO ' . self::TABLE . ' AS c (relationship_id, assembly, assembly_type, component, component_type, valid_from, valid_to, version, added)
             VALUES (:id, :assembly, :assemblyType, :component, :componentType, NULL, :validTo, :version, false)
             ON CONFLICT (relationship_id) DO UPDATE SET valid_to = EXCLUDED.valid_to, version = EXCLUDED.version WHERE c.version < EXCLUDED.version',
            self::row($relationship),
        );
    }

    /**
     * The table; idempotent. Run by the module's migration.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                relationship_id UUID PRIMARY KEY,
                assembly TEXT NOT NULL,
                assembly_type TEXT NOT NULL,
                component TEXT NOT NULL,
                component_type TEXT NOT NULL,
                valid_from TIMESTAMPTZ,
                valid_to TIMESTAMPTZ,
                version INTEGER NOT NULL,
                added BOOLEAN NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_assembly ON ' . self::TABLE . ' (assembly)',
        ];
    }

    /** @return array{id: string, assembly: string, assemblyType: string, component: string, componentType: string, validTo: ?string, version: int} */
    private static function row(CompositionRelationship $relationship): array
    {
        return [
            'id' => $relationship->relationship,
            'assembly' => $relationship->assembly->value,
            'assemblyType' => $relationship->assembly->type,
            'component' => $relationship->component->value,
            'componentType' => $relationship->component->type,
            'validTo' => $relationship->validTo,
            'version' => $relationship->version,
        ];
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
