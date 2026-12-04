<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Party;

use ArchIM\ProductAttribution\PublishedLanguage\PartyId;

/**
 * Product attribution's reading of Party's registration events, its anti-corruption layer: from
 * `public.party.person_registered` and `public.party.organization_registered` it takes only the party id, the kind (from
 * the event's name), the version and the moment of registration, in UTC. Names, roles and identifiers stay in Party.
 */
final readonly class RegisteredParty
{
    public const string PERSON_REGISTERED = 'public.party.person_registered';
    public const string ORGANIZATION_REGISTERED = 'public.party.organization_registered';

    private function __construct(
        public PartyId $party,
        public string $kind,
        public int $version,
        public \DateTimeImmutable $registeredAt,
    ) {}

    /** @param array<string, mixed> $payload as it arrives, decoded JSON */
    public static function fromPayload(string $publicName, array $payload): self
    {
        $kind = match ($publicName) {
            self::PERSON_REGISTERED => 'person',
            self::ORGANIZATION_REGISTERED => 'organization',
            default => throw new \InvalidArgumentException('Not a registration of a party: ' . $publicName),
        };

        return new self(
            PartyId::ofString($payload['id']),
            $kind,
            (int) $payload['version'],
            new \DateTimeImmutable($payload['registeredAt'])->setTimezone(new \DateTimeZone('UTC')),
        );
    }
}
