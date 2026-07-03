<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

class IterableValueObject
{
    public function __construct(
        public readonly string $value,
    ) {
    }
}
