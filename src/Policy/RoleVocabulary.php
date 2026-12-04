<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\Policy;

use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\ProposedProductPartyLink;
use Assert\Assertion;

/** A customer rule: only the roles of the customer's vocabulary, for example manufacturer, brand owner and importer. */
final readonly class RoleVocabulary implements ProductPartyLinkDefiningPolicy
{
    /** @var list<string> */
    private array $roles;

    public function __construct(ProductPartyRole ...$roles)
    {
        Assertion::notEmpty($roles, 'A role vocabulary needs at least one role');
        $this->roles = array_values(array_map(static fn(ProductPartyRole $role): string => $role->name, $roles));
    }

    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        if (\in_array($proposed->role->name, $this->roles, true)) {
            return null;
        }

        return \sprintf('Role %s is not in the vocabulary (%s)', $proposed->role, implode(', ', $this->roles));
    }
}
