<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class DtoCastModel extends Model
{
    public $timestamps = false;

    protected $table = 'dto_cast_models';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'profile' => ContractDto::class,
            'secondary_profile' => ContractDto::class,
            'entries' => ContractChildDto::asCollection(),
        ];
    }
}
