<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\ReadModel;

use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The read side of product–party links, answered by `Infrastructure\ReadModel\DbalProductAttributionQueries` from the
 * links kept in the command's transaction (`ProductPartyLinksProjection`) and, for the components of an assembly, from
 * Product attribution's own record of Product's compositions. Used by Product attribution's own HTTP API; other modules
 * keep their own projections of its public events.
 */
#[DbalTransaction]
interface ProductAttributionQueriesGateway
{
    public const string LINK = 'product_attribution.read.link';
    public const string PARTIES_OF_PRODUCT = 'product_attribution.read.parties-of-product';
    public const string PRODUCTS_OF_PARTY = 'product_attribution.read.products-of-party';
    public const string PARTIES_OF_COMPONENTS = 'product_attribution.read.parties-of-components';

    /** The link as it was added, with its validity now; null when there is none of this id. */
    #[BusinessMethod(self::LINK)]
    public function link(#[Payload] ProductPartyLinkId $linkId): ?ProductPartyLinkRecord;

    /**
     * Links stay when a definition is withdrawn (who manufactured a product remains a fact), so the result may hold a
     * withdrawn product.
     *
     * @return list<ProductPartyLinkRecord> by role, then party
     */
    #[BusinessMethod(self::PARTIES_OF_PRODUCT)]
    public function partiesOf(#[Payload] FindPartiesOfProduct $query): array;

    /**
     * Includes the links of withdrawn definitions, as `partiesOf`.
     *
     * @return list<ProductPartyLinkRecord> by role, then product
     */
    #[BusinessMethod(self::PRODUCTS_OF_PARTY)]
    public function productsOf(#[Payload] FindProductsOfParty $query): array;

    /** @return list<ComponentPartyRecord> depth first, as Product explodes the assembly */
    #[BusinessMethod(self::PARTIES_OF_COMPONENTS)]
    public function partiesOfComponents(#[Payload] FindPartiesOfComponents $query): array;
}
