<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\BaseDto;

class ScalarUnionDto extends BaseDto
{
    public int|string $value;
}
