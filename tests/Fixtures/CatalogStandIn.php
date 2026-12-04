<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Fixtures;

/**
 * A consumer of Product attribution in another deployment, as Catalog is: it follows the parties behind products from
 * the public events alone, to show them on offers. It reads only the fields it needs, so the contract it depends on is
 * what the schemas require.
 */
final class CatalogStandIn
{
    /** @var array<string, array{product: string, role: string, party: string, validTo: ?string}> manufacturer and brand on offers */
    public array $partyLinks = [];

    /** @param array<string, mixed> $payload as received, decoded JSON */
    public function receive(string $publicName, array $payload): void
    {
        match ($publicName) {
            'public.product_attribution.product_party_link_added', 'public.product_attribution.product_party_link_invalidated' => $this->partyLinks[$payload['id']] = [
                'product' => $payload['product']['value'],
                'role' => $payload['role'],
                'party' => $payload['party'],
                'validTo' => $payload['validTo'],
            ],
            default => throw new \LogicException('Not followed: ' . $publicName),
        };
    }

    /**
     * Parties in `role` of `productId` at `at`, by the links' ends as published (a link's start is not kept here).
     *
     * @return list<string>
     */
    public function partiesOf(string $productId, string $role, \DateTimeImmutable $at): array
    {
        $parties = [];
        foreach ($this->partyLinks as $link) {
            if ($link['product'] === $productId && $link['role'] === $role && ($link['validTo'] === null || new \DateTimeImmutable($link['validTo']) >= $at)) {
                $parties[] = $link['party'];
            }
        }

        return $parties;
    }
}
