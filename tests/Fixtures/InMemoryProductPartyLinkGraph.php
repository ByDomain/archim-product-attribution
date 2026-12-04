<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Fixtures;

use ArchIM\ProductAttribution\Event\ProductPartyLinkAdded;
use ArchIM\ProductAttribution\Event\ProductPartyLinkInvalidated;
use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\Validity;
use Ecotone\Modelling\Attribute\EventHandler;

/**
 * `ProductPartyLinkGraph` in memory for the model tests: it follows the links' private events as the read model does,
 * and knows the products a test says Product has published (`publish()`, `withdraw()`) and the parties a test says Party
 * has registered (`know()`), as Product attribution's records of their public events would.
 */
final class InMemoryProductPartyLinkGraph implements ProductPartyLinkGraph
{
    /** @var array<string, array{from: \DateTimeImmutable, until: ?\DateTimeImmutable}> published period by product id */
    private array $published = [];

    /** @var array<string, true> */
    private array $knownParties = [];

    /** @var array<string, array{product: string, role: string, party: string, validity: Validity}> */
    private array $links = [];

    public function know(PartyId ...$parties): void
    {
        foreach ($parties as $party) {
            $this->knownParties[(string) $party] = true;
        }
    }

    public function publish(ProductId $product, \DateTimeImmutable $from): void
    {
        $this->published[$product->value] ??= ['from' => $from, 'until' => null];
    }

    public function withdraw(ProductId $product, \DateTimeImmutable $from): void
    {
        $this->published[$product->value]['until'] = $from;
    }

    #[EventHandler(endpointId: 'fixture.party_link_graph.link_added')]
    public function whenLinkAdded(ProductPartyLinkAdded $event): void
    {
        $this->links[(string) $event->linkId] = ['product' => $event->product->value, 'role' => $event->role->name, 'party' => (string) $event->party, 'validity' => $event->validity];
    }

    #[EventHandler(endpointId: 'fixture.party_link_graph.link_invalidated')]
    public function whenLinkInvalidated(ProductPartyLinkInvalidated $event): void
    {
        $link = &$this->links[(string) $event->linkId];
        $link['validity'] = Validity::between($link['validity']->validFrom, $event->validTo);
    }

    public function isProductPublishedDuring(ProductId $product, Validity $validity): bool
    {
        $period = $this->published[$product->value] ?? null;

        return $period !== null && $period['from'] <= $validity->validTo && ($period['until'] === null || $period['until'] > $validity->validFrom);
    }

    public function isPartyKnown(PartyId $party): bool
    {
        return isset($this->knownParties[(string) $party]);
    }

    public function overlapping(ProductId $product, ProductPartyRole $role, PartyId $party, Validity $validity): int
    {
        return \count(array_filter($this->links, static fn(array $link): bool => $link['product'] === $product->value && $link['role'] === $role->name
            && $link['party'] === (string) $party && self::overlap($link['validity'], $validity)));
    }

    public function inRole(ProductId $product, ProductPartyRole $role, Validity $validity): int
    {
        return \count(array_filter($this->links, static fn(array $link): bool => $link['product'] === $product->value && $link['role'] === $role->name
            && self::overlap($link['validity'], $validity)));
    }

    private static function overlap(Validity $a, Validity $b): bool
    {
        return $a->validFrom <= $b->validTo && $b->validFrom <= $a->validTo;
    }
}
