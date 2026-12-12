<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\PublishedLanguage;

use Assert\Assertion;
use Ramsey\Uuid\Uuid;

/**
 * A product definition as Product attribution refers to it: the `{type, value}` identifier of Product's public events
 * (`TEXT` or `UUID`). Product attribution's own type; Product's classes are never used (module-conventions.md). Two
 * identifiers are the same product when their values are equal, as `id` in Product's definition events carries only the
 * value; a UUID is held in lower case, as Product holds and publishes it, whatever case it is given in.
 */
final readonly class ProductId implements \Stringable
{
    public const string TEXT = 'TEXT';
    public const string UUID = 'UUID';

    private function __construct(
        public string $type,
        public string $value,
    ) {}

    public static function of(string $type, string $value): self
    {
        Assertion::inArray($type, [self::TEXT, self::UUID], 'A product identifier is TEXT or UUID, got "%s"');
        Assertion::notBlank($value, 'A product identifier is not blank');
        if ($type === self::UUID) {
            Assertion::uuid($value, 'A UUID product identifier holds a UUID, got "%s"');
            $value = Uuid::fromString($value)->toString();
        }

        return new self($type, $value);
    }

    public static function text(string $value): self
    {
        return self::of(self::TEXT, $value);
    }

    /** @param array{type: string, value: string} $identifier as in Product's public events */
    public static function fromArray(array $identifier): self
    {
        return self::of($identifier['type'], $identifier['value']);
    }

    /** @return array{type: string, value: string} as in Product's public events */
    public function toArray(): array
    {
        return ['type' => $this->type, 'value' => $this->value];
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
