<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\BaseDto;

class UnsupportedUnionDto extends BaseDto
{
    public array|ContractChildDto $child;
}
