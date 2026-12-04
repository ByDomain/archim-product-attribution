<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution;

use Assert\Assertion;

/**
 * The role a party plays for a product: `manufacturer`, `brand-owner`, `importer`, `responsible-person`, … Product
 * attribution's own vocabulary, configured per customer (`RoleVocabulary`). It is not a role of the party in Party: a party that
 * manufactures a product need not be described as a manufacturer anywhere else.
 */
final readonly class ProductPartyRole implements \Stringable
{
    public const string MANUFACTURER = 'manufacturer';
    public const string BRAND_OWNER = 'brand-owner';
    public const string IMPORTER = 'importer';

    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Assertion::regex($name, '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', 'A product–party role is a lower-case name with hyphens, got "%s"');
        Assertion::maxLength($name, 64, 'A product–party role has at most 64 characters');

        return new self($name);
    }

    public static function manufacturer(): self
    {
        return new self(self::MANUFACTURER);
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
