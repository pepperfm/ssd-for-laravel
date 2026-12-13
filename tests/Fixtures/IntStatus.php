<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

enum IntStatus: int
{
    case Pending = 0;
    case Ready = 1;
}
