<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\MapName;
use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class MagicSetterDto extends BaseDto
{
    #[MapName('child_payload')]
    public ContractChildDto $child;

    #[MapName('item_payloads')]
    #[ToIterable(ToIterable::ARRAY, ContractChildDto::class)]
    public array $items = [];
}
