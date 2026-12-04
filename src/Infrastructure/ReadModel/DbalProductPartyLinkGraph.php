<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\ReadModel;

use ArchIM\ProductAttribution\Infrastructure\Converter\StoredValues;
use ArchIM\ProductAttribution\Infrastructure\Party\KnownParties;
use ArchIM\ProductAttribution\Infrastructure\Product\KnownProducts;
use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\Validity;
use Doctrine\DBAL\Connection;
use Interop\Queue\ConnectionFactory;

/**
 * `ProductPartyLinkGraph` over the links, written in the command's transaction, and Product attribution's records of
 * the products and parties it knows from their owners' public events.
 */
final readonly class DbalProductPartyLinkGraph implements ProductPartyLinkGraph
{
    private const string LINKS = ProductPartyLinksProjection::TABLE;

    /** The link `l` overlaps the period from `:validFrom` to `:validTo` (both inclusive, null is open). */
    private const string OVERLAPS = '(CAST(:validFrom AS timestamptz) IS NULL OR l.valid_to IS NULL OR l.valid_to >= CAST(:validFrom AS timestamptz))
        AND (CAST(:validTo AS timestamptz) IS NULL OR l.valid_from IS NULL OR l.valid_from <= CAST(:validTo AS timestamptz))';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    /** Published from its first version until its withdrawal (exclusive), as in Product. */
    public function isProductPublishedDuring(ProductId $product, Validity $validity): bool
    {
        return $this->connection()->fetchOne(
            'SELECT 1 FROM ' . KnownProducts::TABLE . ' p
             WHERE p.product_id = :product AND p.published_from IS NOT NULL
               AND (CAST(:validTo AS timestamptz) IS NULL OR p.published_from <= CAST(:validTo AS timestamptz))
               AND (p.withdrawn_from IS NULL OR CAST(:validFrom AS timestamptz) IS NULL OR p.withdrawn_from > CAST(:validFrom AS timestamptz))',
            ['product' => $product->value, ...StoredValues::validity($validity)],
        ) !== false;
    }

    public function isPartyKnown(PartyId $party): bool
    {
        return $this->connection()->fetchOne('SELECT 1 FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $party]) !== false;
    }

    public function overlapping(ProductId $product, ProductPartyRole $role, PartyId $party, Validity $validity): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT count(*) FROM ' . self::LINKS . ' l WHERE l.product_id = :product AND l.role = :role AND l.party_id = :party AND ' . self::OVERLAPS,
            ['product' => $product->value, 'role' => $role->name, 'party' => (string) $party, ...StoredValues::validity($validity)],
        );
    }

    public function inRole(ProductId $product, ProductPartyRole $role, Validity $validity): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT count(*) FROM ' . self::LINKS . ' l WHERE l.product_id = :product AND l.role = :role AND ' . self::OVERLAPS,
            ['product' => $product->value, 'role' => $role->name, ...StoredValues::validity($validity)],
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
