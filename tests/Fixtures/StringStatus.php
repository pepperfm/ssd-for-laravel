<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

enum StringStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';
}
