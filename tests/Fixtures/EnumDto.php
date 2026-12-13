<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\MapName;
use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class EnumDto extends BaseDto
{
    #[MapName('external_status')]
    public StringStatus $status;

    public ?IntStatus $priority = null;

    #[ToIterable(ToIterable::ARRAY, IntStatus::class)]
    public array $priorities = [];
}
