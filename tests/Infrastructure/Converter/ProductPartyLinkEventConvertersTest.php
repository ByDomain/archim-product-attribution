<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Infrastructure\Converter;

use ArchIM\ProductAttribution\Event;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use ArchIM\Validity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductPartyLinkEventConvertersTest extends TestCase
{
    private const string AT = '2026-11-26T09:00:00.123456+00:00';

    #[Test]
    #[DataProvider('event_provider')]
    public function a_private_event_survives_the_event_store_shape(object $event): void
    {
        self::assertEquals($event, $this->converter('to', $event::class)($this->stored($event)));
    }

    /** @return iterable<string, array{object}> */
    public static function event_provider(): iterable
    {
        $at = new \DateTimeImmutable(self::AT);
        $pen = ProductId::text('pen-p100');
        $bundle = ProductId::of(ProductId::UUID, '0b9e6a52-3c1d-4e8f-a7b6-5d4c3b2a1f0e');

        yield 'link from a date' => [new Event\ProductPartyLinkAdded(ProductPartyLinkId::random(), $pen, ProductPartyRole::manufacturer(), PartyId::random(), Validity::from($at), $at)];
        yield 'link always valid' => [new Event\ProductPartyLinkAdded(ProductPartyLinkId::random(), $bundle, ProductPartyRole::of('brand-owner'), PartyId::random(), Validity::always(), $at)];
        yield 'link invalidated' => [new Event\ProductPartyLinkInvalidated(ProductPartyLinkId::random(), $pen, ProductPartyRole::of('importer'), PartyId::random(), $at->modify('+1 month'), $at)];
    }

    /** @return array<string, mixed> as stored: through JSON */
    private function stored(object $event): array
    {
        return json_decode(json_encode($this->converter('from', $event::class)($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function converter(string $direction, string $eventClass): \Closure
    {
        $converters = new ProductPartyLinkEventConverters();
        foreach (new \ReflectionObject($converters)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $type = $direction === 'from' ? $method->getParameters()[0]->getType() : $method->getReturnType();
            if ($type instanceof \ReflectionNamedType && $type->getName() === $eventClass) {
                return $method->getClosure($converters);
            }
        }

        self::fail(\sprintf('No converter %s %s', $direction, $eventClass));
    }

    #[Test]
    public function a_stored_date_in_another_shape_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Not a stored date: 2026-11-26 09:00');

        StoredValues::toDate('2026-11-26 09:00');
    }
}
