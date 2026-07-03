<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class RawIterableDto extends BaseDto
{
    #[ToIterable(ToIterable::ARRAY)]
    public array $items = [];
}
