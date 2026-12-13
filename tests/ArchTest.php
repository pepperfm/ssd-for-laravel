<?php

declare(strict_types=1);

use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Support\Arrayable;
use Pepperfm\Ssd\BaseDto;

arch('debug')
    ->expect(['dd', 'dump', 'env', 'ray'])
    ->each->not->toBeUsed();

test('base dto')
    ->expect(BaseDto::class)->toBeAbstract()
    ->and(BaseDto::class)->toImplement(Arrayable::class)
    ->and(BaseDto::class)->toImplement(JsonSerializable::class)
    ->and(BaseDto::class)->toImplement(Castable::class);
