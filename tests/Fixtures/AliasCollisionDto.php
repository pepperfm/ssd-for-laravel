<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\BaseDto;

class AliasCollisionDto extends BaseDto
{
    public string $fooBar;

    public string $foo_bar;
}
