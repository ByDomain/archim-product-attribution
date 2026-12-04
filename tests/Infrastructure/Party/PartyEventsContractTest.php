<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Party;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Testing\JsonSchemaContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The consumer side of Party's registration events: Product attribution reads every example of Party's schemas, as the
 * payload arrives from Party's deployment. Only the JSON files are shared, never Party's classes; a renamed or reshaped
 * event fails here.
 */
final class PartyEventsContractTest extends TestCase
{
    private const string PARTY_SCHEMAS = PartyContract::PUBLIC_EVENTS;

    /** @return iterable<string, array{string, string}> */
    public static function registration_provider(): iterable
    {
        yield 'person' => [RegisteredParty::PERSON_REGISTERED, 'person'];
        yield 'organization' => [RegisteredParty::ORGANIZATION_REGISTERED, 'organization'];
    }

    #[Test]
    #[DataProvider('registration_provider')]
    public function product_attribution_reads_every_example_of_a_registration_party_publishes(string $publicName, string $kind): void
    {
        $schema = self::PARTY_SCHEMAS . $publicName . '.json';
        self::assertFileExists($schema, 'Product attribution subscribes to a name Party publishes');

        foreach (JsonSchemaContract::examples($schema) as $example) {
            JsonSchemaContract::assertMatches($schema, $example);
            $party = RegisteredParty::fromPayload($publicName, $example);

            self::assertSame($example['id'], (string) $party->party);
            self::assertSame($kind, $party->kind);
            self::assertSame($example['version'], $party->version);
            self::assertEquals(new \DateTimeImmutable($example['registeredAt']), $party->registeredAt);
        }
    }

    #[Test]
    public function the_moment_of_registration_is_kept_in_utc(): void
    {
        $example = JsonSchemaContract::examples(self::PARTY_SCHEMAS . RegisteredParty::PERSON_REGISTERED . '.json')[0];

        $party = RegisteredParty::fromPayload(RegisteredParty::PERSON_REGISTERED, ['registeredAt' => '2026-11-25T12:15:30.123456+02:00'] + $example);

        self::assertSame('2026-11-25T10:15:30.123456+00:00', $party->registeredAt->format('Y-m-d\TH:i:s.uP'));
    }

    #[Test]
    public function an_event_that_is_not_a_registration_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Not a registration of a party: public.party.role_added');
        RegisteredParty::fromPayload('public.party.role_added', ['id' => '3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b', 'version' => 2, 'registeredAt' => '2026-11-25T10:15:30+00:00']);
    }
}
