<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class LegacyIterableDeclarationDto extends BaseDto
{
    #[ToIterable(ContractChildDto::class)]
    public array $items = [];
}
