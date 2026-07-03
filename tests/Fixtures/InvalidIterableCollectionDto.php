<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class InvalidIterableCollectionDto extends BaseDto
{
    #[ToIterable('Pepperfm\Ssd\Tests\Fixtures\MissingCollection', ContractChildDto::class)]
    public array $items = [];
}
