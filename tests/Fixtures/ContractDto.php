<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\MapName;
use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class ContractDto extends BaseDto
{
    #[MapName('external_name')]
    public string $displayName;

    public string $required;

    public ?string $nullable = null;

    public ContractChildDto $child;

    #[ToIterable(ToIterable::ARRAY, ContractChildDto::class)]
    public array $items = [];
}
