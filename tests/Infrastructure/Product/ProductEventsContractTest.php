<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Product;

use ArchIM\Contract\Product\ProductContract;
use ArchIM\Testing\JsonSchemaContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The consumer side of Product's public events: Product attribution reads every example of Product's schemas it
 * subscribes to, as the payload arrives from Product's deployment. Only the JSON files are shared, never Product's
 * classes; a renamed or reshaped event fails here.
 */
final class ProductEventsContractTest extends TestCase
{
    private const string PRODUCT_SCHEMAS = ProductContract::PUBLIC_EVENTS;

    /** @return iterable<string, array{string}> */
    public static function published_provider(): iterable
    {
        yield 'product type' => [PublishedProductVersion::PRODUCT_TYPE];
        yield 'package type' => [PublishedProductVersion::PACKAGE_TYPE];
    }

    #[Test]
    #[DataProvider('published_provider')]
    public function product_attribution_reads_every_example_of_a_published_version(string $publicName): void
    {
        $schema = self::PRODUCT_SCHEMAS . $publicName . '.json';
        self::assertFileExists($schema, 'Product attribution subscribes to a name Product publishes');

        foreach (JsonSchemaContract::examples($schema) as $example) {
            JsonSchemaContract::assertMatches($schema, $example);
            $version = PublishedProductVersion::fromPayload($publicName, $example);

            self::assertSame($example['id'], $version->product);
            self::assertSame($example['definition']['id']['value'], $version->product, 'the value of Product\'s {type, value} identifier');
            self::assertSame($example['version'], $version->version);
            self::assertSame($example['versionNumber'], $version->versionNumber);
            self::assertEquals(new \DateTimeImmutable($example['validFrom']), $version->validFrom);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function withdrawn_provider(): iterable
    {
        yield 'product type' => [WithdrawnProduct::PRODUCT_TYPE];
        yield 'package type' => [WithdrawnProduct::PACKAGE_TYPE];
    }

    #[Test]
    #[DataProvider('withdrawn_provider')]
    public function product_attribution_reads_every_example_of_a_withdrawal(string $publicName): void
    {
        $schema = self::PRODUCT_SCHEMAS . $publicName . '.json';
        self::assertFileExists($schema, 'Product attribution subscribes to a name Product publishes');

        foreach (JsonSchemaContract::examples($schema) as $example) {
            JsonSchemaContract::assertMatches($schema, $example);
            $withdrawal = WithdrawnProduct::fromPayload($publicName, $example);

            self::assertSame($example['id'], $withdrawal->product);
            self::assertSame($example['version'], $withdrawal->version);
            self::assertEquals(new \DateTimeImmutable($example['withdrawnFrom']), $withdrawal->withdrawnFrom);
        }
    }

    /** @return iterable<string, array{string, list<string>}> event, fields read */
    public static function relationship_provider(): iterable
    {
        yield 'relationship added' => [CompositionRelationship::ADDED, ['id', 'version', 'from', 'type', 'to', 'validFrom', 'validTo']];
        yield 'relationship invalidated' => [CompositionRelationship::INVALIDATED, ['id', 'version', 'from', 'type', 'to', 'validTo']];
    }

    /** @param list<string> $fields */
    #[Test]
    #[DataProvider('relationship_provider')]
    public function product_attribution_reads_every_example_of_a_relationship(string $publicName, array $fields): void
    {
        $schemaFile = self::PRODUCT_SCHEMAS . $publicName . '.json';
        self::assertFileExists($schemaFile, 'Product attribution subscribes to a name Product publishes');
        $schema = json_decode((string) file_get_contents($schemaFile), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([], array_values(array_diff($fields, $schema['required'])), 'Product requires what Product attribution reads');
        $definitions = json_decode((string) file_get_contents(self::PRODUCT_SCHEMAS . 'product.definitions.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('product.definitions.json#/$defs/relationshipType', $schema['properties']['type']['$ref']);
        self::assertContains(CompositionRelationship::CONSISTS_OF, $definitions['$defs']['relationshipType']['enum'], 'Product still names the composition CONSISTS_OF');

        $compositions = 0;
        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            JsonSchemaContract::assertMatches($schemaFile, $example);
            $relationship = CompositionRelationship::fromPayload($publicName, $example);

            self::assertSame($example['id'], $relationship->relationship);
            self::assertSame($example['version'], $relationship->version);
            self::assertSame([$example['from'], $example['to']], [$relationship->assembly->toArray(), $relationship->component->toArray()]);
            self::assertSame($example['type'] === 'CONSISTS_OF', $relationship->isComposition());
            $compositions += (int) $relationship->isComposition();
        }
        self::assertGreaterThan(0, $compositions, 'an example of a composition');
    }

    #[Test]
    public function moments_are_kept_in_utc(): void
    {
        $published = JsonSchemaContract::examples(self::PRODUCT_SCHEMAS . PublishedProductVersion::PRODUCT_TYPE . '.json')[0];
        $withdrawn = JsonSchemaContract::examples(self::PRODUCT_SCHEMAS . WithdrawnProduct::PRODUCT_TYPE . '.json')[0];
        $composition = JsonSchemaContract::examples(self::PRODUCT_SCHEMAS . CompositionRelationship::ADDED . '.json')[0];

        self::assertSame('2026-11-30T22:00:00.000000+00:00', PublishedProductVersion::fromPayload(PublishedProductVersion::PRODUCT_TYPE, ['validFrom' => '2026-12-01T00:00:00.000000+02:00'] + $published)->validFrom->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('2027-08-31T22:00:00.000000+00:00', WithdrawnProduct::fromPayload(WithdrawnProduct::PRODUCT_TYPE, ['withdrawnFrom' => '2027-09-01T00:00:00.000000+02:00'] + $withdrawn)->withdrawnFrom->format('Y-m-d\TH:i:s.uP'));
        $relationship = CompositionRelationship::fromPayload(CompositionRelationship::ADDED, ['validFrom' => '2026-12-01T00:00:00.000000+02:00', 'validTo' => '2027-01-01T00:00:00.000000+01:00'] + $composition);
        self::assertSame(['2026-11-30T22:00:00.000000+00:00', '2026-12-31T23:00:00.000000+00:00'], [$relationship->validFrom, $relationship->validTo]);
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function other_kind_provider(): iterable
    {
        yield 'withdrawal read as a version' => [static fn() => PublishedProductVersion::fromPayload(WithdrawnProduct::PRODUCT_TYPE, []), 'Not a published version of a definition: ' . WithdrawnProduct::PRODUCT_TYPE];
        yield 'relationship read as a withdrawal' => [static fn() => WithdrawnProduct::fromPayload(CompositionRelationship::ADDED, []), 'Not a withdrawal of a definition: ' . CompositionRelationship::ADDED];
        yield 'version read as a relationship' => [static fn() => CompositionRelationship::fromPayload(PublishedProductVersion::PRODUCT_TYPE, []), 'Not a relationship between products: ' . PublishedProductVersion::PRODUCT_TYPE];
    }

    /** @param \Closure(): mixed $read */
    #[Test]
    #[DataProvider('other_kind_provider')]
    public function an_event_of_another_kind_is_refused(\Closure $read, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        $read();
    }

}
