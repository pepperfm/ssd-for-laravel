<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Attributes;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
class ToIterable
{
    public const string ARRAY = 'array';

    public function __construct(
        public string $collectionType,
        public ?string $itemType = null,
    ) {
    }
}
