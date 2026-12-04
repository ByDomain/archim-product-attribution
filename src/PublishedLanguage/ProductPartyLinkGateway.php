<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\PublishedLanguage;

use ArchIM\ProductAttribution\PublishedLanguage\Command\AddProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\Command\InvalidateProductPartyLink;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Links between products and the parties behind them. Read them from `ProductAttributionQueriesGateway` (parties of a product,
 * products of a party, parties of an assembly's components). A gateway call does not go through the command bus, so
 * `#[DbalTransaction]` makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface ProductPartyLinkGateway
{
    final public const string ADD = 'product_attribution.link.add';
    final public const string INVALIDATE = 'product_attribution.link.invalidate';

    #[BusinessMethod(self::ADD)]
    public function add(#[Payload] AddProductPartyLink $command): void;

    #[BusinessMethod(self::INVALIDATE)]
    public function invalidate(#[Payload] InvalidateProductPartyLink $command): void;
}
