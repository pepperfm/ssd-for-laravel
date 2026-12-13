<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Concerns;

use Pepperfm\Ssd\DtoMetadata;

trait BuildsDtoMetadata
{
    private static function metadata(): array
    {
        return DtoMetadata::for(static::class);
    }
}
