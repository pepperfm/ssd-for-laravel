<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class InvalidIterableCastDto extends BaseDto
{
    #[ToIterable(ContractChildDto::class, 'Pepperfm\Ssd\Tests\Fixtures\MissingCollection')]
    public array $items = [];
}
