<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class InvalidIterableItemDto extends BaseDto
{
    #[ToIterable(ToIterable::ARRAY, 'Pepperfm\Ssd\Tests\Fixtures\MissingItemDto')]
    public array $items = [];
}
