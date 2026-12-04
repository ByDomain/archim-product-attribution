<?php

declare(strict_types=1);

namespace ArchIM\ProductAttribution\PublishedLanguage\Exception;

/** A product–party link the defining policies do not allow; the message says why. */
final class ProductPartyLinkNotAllowed extends \DomainException {}
