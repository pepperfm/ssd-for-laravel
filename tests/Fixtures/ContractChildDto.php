<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\BaseDto;

class ContractChildDto extends BaseDto
{
    public string $value;

    public ?string $label = null;
}
