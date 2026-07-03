<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class ArrayObjectIterableDto extends BaseDto
{
    #[ToIterable(\ArrayObject::class, ContractChildDto::class)]
    public \ArrayObject $items;
}
