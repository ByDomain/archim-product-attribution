<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Product;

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
 * Product attribution's own record of the definitions Product published, fed by Product's public events (ADR 0021):
 * for each definition, the moment its first version is valid from and the moment it was withdrawn. The defining policy
 * `ProductPublished` reads it (`DbalProductPartyLinkGraph`). Product is another deployment: the events arrive over the
 * Distributed Bus, are deduplicated by their public id and handled on the `product_attribution.product_events` DBAL
 * channel. The table is created by the module's migration: links are checked against it before the first event
 * arrives.
 *
 * Idempotent and independent of the order of delivery, as public-events.md requires: a published version only moves
 * the start back to the earliest version seen, and a withdrawal only sets the moment from which nothing is valid, so a
 * withdrawal arriving first records a definition not yet published, which no link sees. Definitions published before
 * Product attribution was deployed arrive when Product re-publishes its history (ADR 0010).
 */
final readonly class KnownProducts
{
    public const string TABLE = 'product_attribution_known_products';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'product_attribution.product.product_type_version_published')]
    #[Asynchronous(ProductAttributionConfig::PRODUCT_EVENTS)]
    #[EventHandler(listenTo: PublishedProductVersion::PRODUCT_TYPE, endpointId: 'product_attribution.product.product_type_version_published')]
    public function whenProductTypeVersionPublished(array $payload): void
    {
        $this->recordVersion(PublishedProductVersion::fromPayload(PublishedProductVersion::PRODUCT_TYPE, $payload));
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'product_attribution.product.package_type_version_published')]
    #[Asynchronous(ProductAttributionConfig::PRODUCT_EVENTS)]
    #[EventHandler(listenTo: PublishedProductVersion::PACKAGE_TYPE, endpointId: 'product_attribution.product.package_type_version_published')]
    public function whenPackageTypeVersionPublished(array $payload): void
    {
        $this->recordVersion(PublishedProductVersion::fromPayload(PublishedProductVersion::PACKAGE_TYPE, $payload));
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'product_attribution.product.product_type_withdrawn')]
    #[Asynchronous(ProductAttributionConfig::PRODUCT_EVENTS)]
    #[EventHandler(listenTo: WithdrawnProduct::PRODUCT_TYPE, endpointId: 'product_attribution.product.product_type_withdrawn')]
    public function whenProductTypeWithdrawn(array $payload): void
    {
        $this->recordWithdrawal(WithdrawnProduct::fromPayload(WithdrawnProduct::PRODUCT_TYPE, $payload));
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'product_attribution.product.package_type_withdrawn')]
    #[Asynchronous(ProductAttributionConfig::PRODUCT_EVENTS)]
    #[EventHandler(listenTo: WithdrawnProduct::PACKAGE_TYPE, endpointId: 'product_attribution.product.package_type_withdrawn')]
    public function whenPackageTypeWithdrawn(array $payload): void
    {
        $this->recordWithdrawal(WithdrawnProduct::fromPayload(WithdrawnProduct::PACKAGE_TYPE, $payload));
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
                product_id TEXT PRIMARY KEY,
                published_from TIMESTAMPTZ,
                withdrawn_from TIMESTAMPTZ
            )',
        ];
    }

    private function recordVersion(PublishedProductVersion $version): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO ' . self::TABLE . ' AS p (product_id, published_from) VALUES (:product, :validFrom)
             ON CONFLICT (product_id) DO UPDATE SET published_from = LEAST(COALESCE(p.published_from, EXCLUDED.published_from), EXCLUDED.published_from)',
            ['product' => $version->product, 'validFrom' => StoredValues::date($version->validFrom)],
        );
    }

    private function recordWithdrawal(WithdrawnProduct $withdrawal): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (product_id, withdrawn_from) VALUES (:product, :withdrawnFrom)
             ON CONFLICT (product_id) DO UPDATE SET withdrawn_from = EXCLUDED.withdrawn_from',
            ['product' => $withdrawal->product, 'withdrawnFrom' => StoredValues::date($withdrawal->withdrawnFrom)],
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
