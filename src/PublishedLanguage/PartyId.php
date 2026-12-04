<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\PublishedLanguage;

use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * A party as Product attribution knows it: the id of a party registered in Party, taken from Party's public events.
 * Product attribution holds its own identifier and never Party's classes (ADR 0021); names and addresses stay in Party.
 */
final readonly class PartyId implements \Stringable
{
    public function __construct(public UuidInterface $value) {}

    public function __toString(): string
    {
        return $this->value->toString();
    }

    public static function of(UuidInterface $value): self
    {
        return new self($value);
    }

    public static function ofString(string $value): self
    {
        return new self(Uuid::fromString($value));
    }

    public static function random(): self
    {
        return new self(Uuid::uuid4());
    }

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }
}
