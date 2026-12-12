<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\ReadModel;

use ArchIM\ProductAttribution\Infrastructure\Converter\StoredValues;
use ArchIM\ProductAttribution\Infrastructure\Product\Compositions;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use ArchIM\ProductAttribution\ReadModel\ComponentPartyRecord;
use ArchIM\ProductAttribution\ReadModel\FindPartiesOfComponents;
use ArchIM\ProductAttribution\ReadModel\FindPartiesOfProduct;
use ArchIM\ProductAttribution\ReadModel\FindProductsOfParty;
use ArchIM\ProductAttribution\ReadModel\ProductAttributionQueriesGateway;
use ArchIM\ProductAttribution\ReadModel\ProductPartyLinkRecord;
use Doctrine\DBAL\Connection;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ecotone\Modelling\Attribute\QueryHandler;
use Interop\Queue\ConnectionFactory;

/**
 * Answers `ProductAttributionQueriesGateway` from the table of `ProductPartyLinksProjection` and Product attribution's
 * record of Product's compositions (`Compositions`). A query without a moment asks about now, as told by Ecotone's
 * clock.
 */
final readonly class DbalProductAttributionQueries
{
    private const string LINKS = ProductPartyLinksProjection::TABLE;
    private const string COMPOSITIONS = Compositions::TABLE;

    /** Levels of an assembly followed, as in Product; far beyond any real structure, and within a PostgreSQL integer. */
    private const int MAX_DEPTH = 100;

    /** The composition `c` is valid at `:at` (both ends inclusive, null is open); one not yet `added` is skipped. */
    private const string COMPOSITION_VALID_AT = 'c.added AND (c.valid_from IS NULL OR c.valid_from <= :at) AND (c.valid_to IS NULL OR c.valid_to >= :at)';

    /**
     * The components of `:product` valid at `:at` as the CTE `bom`, depth first down to `:maxLevel`: each component with
     * its assembly, level and path, as Product explodes an assembly.
     */
    private const string COMPOSITION = 'WITH RECURSIVE bom AS (
                SELECT c.component, c.component_type, c.assembly, c.assembly_type, 1 AS level, ARRAY[c.assembly, c.component] AS path
                  FROM ' . self::COMPOSITIONS . ' c
                 WHERE c.assembly = :product AND ' . self::COMPOSITION_VALID_AT . '
                UNION ALL
                SELECT c.component, c.component_type, c.assembly, c.assembly_type, b.level + 1, b.path || c.component
                  FROM ' . self::COMPOSITIONS . ' c JOIN bom b ON c.assembly = b.component
                 WHERE ' . self::COMPOSITION_VALID_AT . ' AND b.level < :maxLevel AND NOT c.component = ANY(b.path)
            )';

    /** The link `l` is valid at `:at` (both ends inclusive, null is open). */
    private const string LINK_VALID_AT = '(l.valid_from IS NULL OR l.valid_from <= :at) AND (l.valid_to IS NULL OR l.valid_to >= :at)';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[QueryHandler(ProductAttributionQueriesGateway::LINK)]
    public function link(#[Payload] ProductPartyLinkId $linkId): ?ProductPartyLinkRecord
    {
        $row = $this->connection()->fetchAssociative('SELECT * FROM ' . self::LINKS . ' WHERE link_id = CAST(:link AS uuid)', ['link' => (string) $linkId]);

        return $row === false ? null : self::linkOf($row);
    }

    /** @return list<ProductPartyLinkRecord> */
    #[QueryHandler(ProductAttributionQueriesGateway::PARTIES_OF_PRODUCT)]
    public function partiesOf(#[Payload] FindPartiesOfProduct $query, #[Reference] EcotoneClockInterface $clock): array
    {
        return $this->links('l.product_id = :subject', $query->productId->value, $query->role, $query->at ?? $clock->now(), 'l.role, l.party_id');
    }

    /** @return list<ProductPartyLinkRecord> */
    #[QueryHandler(ProductAttributionQueriesGateway::PRODUCTS_OF_PARTY)]
    public function productsOf(#[Payload] FindProductsOfParty $query, #[Reference] EcotoneClockInterface $clock): array
    {
        return $this->links('l.party_id = CAST(:subject AS uuid)', (string) $query->party, $query->role, $query->at ?? $clock->now(), 'l.role, l.product_id');
    }

    /** @return list<ComponentPartyRecord> */
    #[QueryHandler(ProductAttributionQueriesGateway::PARTIES_OF_COMPONENTS)]
    public function partiesOfComponents(#[Payload] FindPartiesOfComponents $query, #[Reference] EcotoneClockInterface $clock): array
    {
        $role = $query->role === null ? '' : ' AND l.role = :role';
        $rows = $this->connection()->fetchAllAssociative(
            self::COMPOSITION . '
            SELECT b.component, b.component_type, b.assembly, b.assembly_type, b.level, l.role, l.party_id
              FROM bom b JOIN ' . self::LINKS . ' l ON l.product_id = b.component
             WHERE ' . self::LINK_VALID_AT . $role . '
             ORDER BY b.path, l.role, l.party_id',
            [
                'product' => $query->productId->value,
                'at' => StoredValues::date($query->at ?? $clock->now()),
                'maxLevel' => self::MAX_DEPTH,
                ...($query->role === null ? [] : ['role' => $query->role->name]),
            ],
        );

        return array_map(static fn(array $row): ComponentPartyRecord => new ComponentPartyRecord(
            ProductId::of($row['component_type'], $row['component']),
            ProductId::of($row['assembly_type'], $row['assembly']),
            (int) $row['level'],
            ProductPartyRole::of($row['role']),
            PartyId::ofString($row['party_id']),
        ), $rows);
    }

    /** @return list<ProductPartyLinkRecord> */
    private function links(string $subjectCondition, string $subject, ?ProductPartyRole $role, \DateTimeImmutable $at, string $orderBy): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT * FROM ' . self::LINKS . ' l WHERE ' . $subjectCondition . ($role === null ? '' : ' AND l.role = :role') . ' AND ' . self::LINK_VALID_AT . ' ORDER BY ' . $orderBy,
            ['subject' => $subject, 'at' => StoredValues::date($at), ...($role === null ? [] : ['role' => $role->name])],
        );

        return array_map(self::linkOf(...), $rows);
    }

    /** @param array{link_id: string, product_id_type: string, product_id: string, role: string, party_id: string, valid_from: ?string, valid_to: ?string} $row */
    private static function linkOf(array $row): ProductPartyLinkRecord
    {
        return new ProductPartyLinkRecord(
            ProductPartyLinkId::ofString($row['link_id']),
            ProductId::of($row['product_id_type'], $row['product_id']),
            ProductPartyRole::of($row['role']),
            PartyId::ofString($row['party_id']),
            ReadModelConnection::toDate($row['valid_from']),
            ReadModelConnection::toDate($row['valid_to']),
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
