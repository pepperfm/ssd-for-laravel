<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

class EnumCastModel extends DtoCastModel
{
    protected function casts(): array
    {
        return [
            'profile' => EnumDto::class,
            'entries' => EnumDto::asCollection(),
        ];
    }
}
