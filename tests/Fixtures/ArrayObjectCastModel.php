<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class ArrayObjectCastModel extends Model
{
    protected function casts(): array
    {
        return ['profile' => ArrayObjectIterableDto::class];
    }
}
