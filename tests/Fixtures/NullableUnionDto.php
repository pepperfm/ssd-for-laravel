<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\BaseDto;

class NullableUnionDto extends BaseDto
{
    public ?ContractChildDto $child = null;
}
