<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class ValueObjectIterableDto extends BaseDto
{
    #[ToIterable(ToIterable::ARRAY, IterableValueObject::class)]
    public array $items = [];
}
