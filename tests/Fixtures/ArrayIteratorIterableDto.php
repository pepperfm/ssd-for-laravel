<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class ArrayIteratorIterableDto extends BaseDto
{
    #[ToIterable(\ArrayIterator::class, ContractChildDto::class)]
    public \ArrayIterator $items;
}
