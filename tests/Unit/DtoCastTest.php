<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Pepperfm\Ssd\Tests\Fixtures\ContractChildDto;
use Pepperfm\Ssd\Tests\Fixtures\ContractDto;
use Pepperfm\Ssd\Tests\Fixtures\DtoCastModel;

beforeEach(function (): void {
    $socket = getenv('SSD_TEST_PG_SOCKET');

    if ($socket !== false && $socket !== '') {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.url' => null,
            'database.connections.pgsql.host' => $socket,
            'database.connections.pgsql.port' => (int) getenv('SSD_TEST_PG_PORT'),
            'database.connections.pgsql.database' => 'ssd_tests',
            'database.connections.pgsql.username' => 'ssd_test',
            'database.connections.pgsql.password' => '',
            'database.connections.pgsql.sslmode' => 'disable',
        ]);
    } else {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    }

    $schema = app('db')->connection()->getSchemaBuilder();
    $schema->dropIfExists('dto_cast_models');
    $schema->create('dto_cast_models', function (Blueprint $table): void {
        $table->id();
        $table->string('note')->nullable()->unique();
        $table->jsonb('profile')->nullable();
        $table->jsonb('entries')->nullable();
        $table->jsonb('secondary_profile')->nullable();
    });
});

afterEach(function (): void {
    app('db')->connection()->getSchemaBuilder()->dropIfExists('dto_cast_models');
});

test('dto cast persists and hydrates aliases nested dto values and mutable objects', function (): void {
    $model = DtoCastModel::query()->create([
        'profile' => [
            'external_name' => 'Ada',
            'required' => 'present',
            'child' => ['value' => 'nested'],
            'items' => [['value' => 'first']],
        ],
    ])->fresh();

    expect($model->profile)->toBeInstanceOf(ContractDto::class)
        ->and($model->profile->child)->toBeInstanceOf(ContractChildDto::class)
        ->and($model->profile->items[0])->toBeInstanceOf(ContractChildDto::class)
        ->and($model->profile->displayName)->toBe('Ada')
        ->and($model->toArray()['profile'])->toBe($model->profile->toArray());

    $model->profile->child->value = 'updated';
    $model->profile->items[0]->value = 'changed';

    expect($model->isDirty('profile'))->toBeTrue();
    $model->save();

    expect($model->fresh()->profile->child->value)->toBe('updated')
        ->and($model->fresh()->profile->items[0]->value)->toBe('changed');

    $dto = ContractDto::make(external_name: 'Grace');
    $model->profile = $dto;

    expect($model->profile)->toBe($dto);
    $model->save();

    expect($model->fresh()->profile->displayName)->toBe('Grace');
});

test('collection cast hydrates typed entries and persists mutations and keys', function (): void {
    $model = DtoCastModel::query()->create([
        'entries' => ['first' => ['value' => 'one'], 'second' => ContractChildDto::make(value: 'two')],
    ])->fresh();

    expect($model->entries)->toBeInstanceOf(Collection::class)
        ->and($model->entries->keys()->all())->toBe(['first', 'second'])
        ->and($model->entries['first'])->toBeInstanceOf(ContractChildDto::class)
        ->and($model->toArray()['entries'])->toBe($model->entries->toArray());

    $model->entries['first']->value = 'updated';
    $model->entries->put('third', ContractChildDto::make(value: 'three'));
    $model->entries->forget('second');

    expect($model->isDirty('entries'))->toBeTrue();
    $model->save();

    expect($model->fresh()->entries->keys()->all())->toBe(['first', 'third'])
        ->and($model->fresh()->entries['first']->value)->toBe('updated');

    $entries = ContractChildDto::collect([['value' => 'replacement']]);
    $model->entries = $entries;

    expect($model->entries)->toBe($entries);
    $model->save();

    expect($model->fresh()->entries[0]->value)->toBe('replacement');
});

test('casts distinguish null empty collection and empty dto', function (): void {
    $model = DtoCastModel::query()->create(['profile' => null, 'entries' => null])->fresh();

    expect($model->profile)->toBeNull()->and($model->entries)->toBeNull();

    $model->profile = [];
    $model->entries = [];
    $model->save();

    expect($model->fresh()->profile)->toBeInstanceOf(ContractDto::class)
        ->and($model->fresh()->entries->all())->toBe([]);

    $model->profile = null;
    $model->entries = null;
    $model->save();

    expect($model->fresh()->getRawOriginal('profile'))->toBeNull()
        ->and($model->fresh()->getRawOriginal('entries'))->toBeNull();
});

test('casts reject malformed stored json and invalid payloads', function (): void {
    $model = new DtoCastModel();
    $model->setRawAttributes(['profile' => '{broken']);

    expect(fn() => $model->profile)->toThrow(\JsonException::class)
        ->and(fn() => $model->profile = 'invalid')->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $model->entries = [['value' => 'valid'], 3])->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $model->entries = collect([['value' => 'raw']]))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $model->profile = ContractChildDto::make(value: 'wrong'))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => ContractDto::castUsing(['unknown']))->toThrow(\InvalidArgumentException::class);
});

test('json object key order and whitespace do not mark a cast dirty', function (): void {
    $model = new DtoCastModel();
    $model->setRawAttributes([
        'profile' => '{"nullable": null, "items": [], "external_name": "Ada"}',
        'entries' => '[{"label": null, "value": "one"}, {"value": "two", "label": null}]',
    ], true);

    expect($model->profile->displayName)->toBe('Ada')
        ->and($model->entries->count())->toBe(2)
        ->and($model->isDirty())->toBeFalse();

    $model->entries = $model->entries->reverse()->values();

    expect($model->isDirty('entries'))->toBeTrue();
});

test('invalid stored json can be replaced with a valid dto', function (): void {
    $model = new DtoCastModel();
    $model->setRawAttributes(['profile' => '{broken'], true);
    $model->profile = ContractDto::make(external_name: 'repaired');

    expect($model->isDirty('profile'))->toBeTrue();
});

test('reading a dto preserves unknown fields aliases and omitted defaults', function (): void {
    $raw = '{"displayName":"Ada","child":{"value":"nested","future":42},"future_key":{"enabled":true}}';
    $id = app('db')->table('dto_cast_models')->insertGetId(['profile' => $raw]);
    $raw = app('db')->table('dto_cast_models')->where('id', $id)->value('profile');
    $model = DtoCastModel::query()->findOrFail($id);

    expect($model->profile->displayName)->toBe('Ada')
        ->and($model->profile->child->value)->toBe('nested')
        ->and($model->toArray()['profile'])->not->toHaveKey('future_key')
        ->and($model->getAttributes()['profile'])->toBe($raw)
        ->and($model->isDirty('profile'))->toBeFalse();

    $model->note = 'changed';
    $model->save();

    expect($model->fresh()->getRawOriginal('profile'))->toBe($raw);
});

test('repeated getter preserves unchanged collection json', function (string $raw): void {
    $model = (new DtoCastModel())->setRawAttributes(['entries' => $raw], true);

    $first = $model->entries;

    expect($model->entries)->toBe($first)
        ->and($model->getAttributes()['entries'])->toBe($raw)
        ->and($model->isDirty('entries'))->toBeFalse();
})->with([
    '[{"value":"one","future":1}]',
    '{"key":{"value":"one","future":1}}',
    '{}',
    '[]',
    'null',
]);

test('explicit replacement can discard unknown fields', function (): void {
    $model = (new DtoCastModel())->setRawAttributes([
        'profile' => '{"external_name":"Ada","future_key":42}',
    ], true);

    $previous = $model->profile;
    $model->profile = ContractDto::make(external_name: 'Grace');

    expect($model->profile)->not->toBe($previous)
        ->and($model->profile->displayName)->toBe('Grace')
        ->and(json_decode($model->getAttributes()['profile'], true, flags: JSON_THROW_ON_ERROR))->not->toHaveKey('future_key');
});

test('original values and discarded changes do not replace the hydrated dto', function (): void {
    $raw = '{"external_name":"Ada","future_key":42}';
    $id = app('db')->table('dto_cast_models')->insertGetId(['profile' => $raw]);
    $raw = app('db')->table('dto_cast_models')->where('id', $id)->value('profile');
    $model = DtoCastModel::query()->findOrFail($id);
    $dto = $model->profile;

    expect($model->getOriginal('profile'))->not->toBe($dto)
        ->and($model->getOriginal('profile')->displayName)->toBe('Ada');

    $dto->displayName = 'Changed';
    $model->discardChanges();

    expect($model->profile)->not->toBe($dto)
        ->and($model->profile->displayName)->toBe('Ada')
        ->and($model->getAttributes()['profile'])->toBe($raw);
});

test('fresh refreshed and replicated models preserve unknown json independently', function (): void {
    $raw = '{"external_name":"Ada","future_key":42}';
    $id = app('db')->table('dto_cast_models')->insertGetId(['profile' => $raw]);
    $raw = app('db')->table('dto_cast_models')->where('id', $id)->value('profile');
    $model = DtoCastModel::query()->findOrFail($id);
    $dto = $model->profile;
    $fresh = $model->fresh();
    $replica = $model->replicate();

    expect($fresh->profile)->not->toBe($dto)
        ->and($replica->profile)->not->toBe($dto)
        ->and($replica->getAttributes()['profile'])->toBe($raw);

    $updated = '{"external_name":"Grace","future_key":43}';
    app('db')->table('dto_cast_models')->where('id', $id)->update(['profile' => $updated]);
    $updated = app('db')->table('dto_cast_models')->where('id', $id)->value('profile');
    $model->refresh();

    expect($model->profile)->not->toBe($dto)
        ->and($model->profile->displayName)->toBe('Grace')
        ->and($model->getAttributes()['profile'])->toBe($updated)
        ->and($fresh->getAttributes()['profile'])->toBe($raw);
});

test('shallow clone shares dto but must not discard unknown json', function (): void {
    $raw = '{"external_name":"Ada","future_key":42}';
    $model = (new DtoCastModel())->setRawAttributes(['profile' => $raw], true);
    $dto = $model->profile;
    $clone = clone $model;

    expect($clone->profile)->toBe($dto)
        ->and($clone->getAttributes()['profile'])->toBe($raw)
        ->and($model->getAttributes()['profile'])->toBe($raw);
});

test('raw reset without sync discards the previous cast cache', function (): void {
    $model = (new DtoCastModel())->setRawAttributes(['profile' => '{"external_name":"Ada"}'], true);
    $dto = $model->profile;
    $raw = '{"external_name":"Grace","future_key":42}';
    $model->setRawAttributes(['profile' => $raw]);

    expect($model->profile)->not->toBe($dto)
        ->and($model->profile->displayName)->toBe('Grace')
        ->and($model->getAttributes()['profile'])->toBe($raw);
});

test('hydrated attributes on different models do not share state', function (): void {
    $firstRaw = '{"external_name":"Ada","future_key":1}';
    $secondRaw = '{"external_name":"Ada","future_key":2}';
    $first = (new DtoCastModel())->setRawAttributes([
        'profile' => $firstRaw,
        'secondary_profile' => $secondRaw,
    ], true);
    $second = (new DtoCastModel())->setRawAttributes(['profile' => $secondRaw], true);

    expect($first->profile)->not->toBe($first->secondary_profile)
        ->and($first->profile)->not->toBe($second->profile)
        ->and($first->getAttributes()['profile'])->toBe($firstRaw)
        ->and($first->getAttributes()['secondary_profile'])->toBe($secondRaw)
        ->and($second->getAttributes()['profile'])->toBe($secondRaw);
});

test('mutations preserve unknown fields and actual stored aliases', function (): void {
    $id = app('db')->table('dto_cast_models')->insertGetId([
        'profile' => '{"displayName":"Ada","child":{"value":"old","extra":42},"future":{"nested":[1,true]}}',
        'entries' => '[{"value":"old","extra":"keep"}]',
    ]);
    $model = DtoCastModel::query()->findOrFail($id);
    $dto = $model->profile;
    $dto->displayName = 'Grace';
    $dto->child->value = 'new';
    $model->profile = $dto;
    $model->entries[0]->value = 'new';
    $model->save();

    $fresh = $model->fresh();
    $profile = json_decode($fresh->getRawOriginal('profile'), true, flags: JSON_THROW_ON_ERROR);
    $entries = json_decode($fresh->getRawOriginal('entries'), true, flags: JSON_THROW_ON_ERROR);

    expect($profile['displayName'])->toBe('Grace')
        ->and($profile)->not->toHaveKey('external_name')
        ->and($profile['child'])->toEqual(['value' => 'new', 'extra' => 42])
        ->and($profile['future'])->toBe(['nested' => [1, true]])
        ->and($entries[0])->toEqual(['value' => 'new', 'extra' => 'keep'])
        ->and($fresh->profile->child->value)->toBe('new')
        ->and($model->isDirty())->toBeFalse();
});

test('nested collection mutations preserve unknown data for stable item identities', function (): void {
    $model = (new DtoCastModel())->setRawAttributes([
        'profile' => '{"items":[{"value":"old","future":42}]}',
    ], true);

    $model->profile->items[0]->value = 'new';

    expect(json_decode($model->getAttributes()['profile'], true, flags: JSON_THROW_ON_ERROR))
        ->toBe(['items' => [['value' => 'new', 'future' => 42]]]);
});

test('ambiguous alias mutation fails closed', function (): void {
    $model = (new DtoCastModel())->setRawAttributes([
        'profile' => '{"displayName":"old","external_name":"old","extra":42}',
    ], true);

    $model->profile->displayName = 'new';

    expect(fn() => $model->getAttributes())->toThrow(\UnexpectedValueException::class);
});

test('ambiguous changes of collection identity fail closed', function (): void {
    $raw = '[{"value":"same","extra":1},{"value":"same","extra":2}]';
    $model = (new DtoCastModel())->setRawAttributes(['entries' => $raw], true);
    $entries = $model->entries;
    [$entries[0], $entries[1]] = [$entries[1], $entries[0]];

    expect(fn() => $model->getAttributes())->toThrow(\UnexpectedValueException::class);

    $model->entries = ContractChildDto::collect([['value' => 'replacement']]);

    expect($model->entries[0]->value)->toBe('replacement');
});

test('replacing a nested dto with an equal projection cannot transfer unknown fields', function (): void {
    $model = (new DtoCastModel())->setRawAttributes([
        'profile' => '{"external_name":"old","child":{"value":"same","extra":42}}',
    ], true);
    $dto = $model->profile;
    $dto->child = ContractChildDto::make(value: 'same');
    $dto->displayName = 'new';

    expect(fn() => $model->getAttributes())->toThrow(\UnexpectedValueException::class);
});

test('lossy json numbers and duplicate keys are preserved on reads but not rewritten', function (string $raw): void {
    $model = (new DtoCastModel())->setRawAttributes(['profile' => $raw], true);
    $dto = $model->profile;

    expect($model->getAttributes()['profile'])->toBe($raw);
    $dto->displayName = 'new';

    expect(fn() => $model->getAttributes())->toThrow(\UnexpectedValueException::class);
})->with([
    '{"external_name":"old","future":9223372036854775808123}',
    '{"external_name":"old","future":0.123456789012345678901}',
    '{"external_name":"old","future":1,"future":2}',
]);

test('dirty comparison does not hide distinct large numbers', function (): void {
    $cast = ContractDto::castUsing([]);
    $model = new DtoCastModel();

    expect($cast->compare($model, 'profile', '{"n":9223372036854775808123}', '{"n":9223372036854775808124}'))->toBeFalse()
        ->and($cast->compare($model, 'profile', '{"a":1,"b":2}', '{ "b": 2, "a": 1 }'))->toBeTrue();
});

test('raw reset with a live cache fails closed and explicit reset can recover', function (): void {
    $model = (new DtoCastModel())->setRawAttributes(['profile' => '{"external_name":"old"}'], true);
    $dto = $model->profile;
    $raw = '{"external_name":"fresh","future":42}';

    expect(fn() => $model->setRawAttributes(['profile' => $raw], true))->toThrow(\UnexpectedValueException::class);

    $model->setRawAttributes(['profile' => $raw])->syncOriginal();

    expect($model->profile)->not->toBe($dto)
        ->and($model->getAttributes()['profile'])->toBe($raw);
});

test('a stale dto cannot silently replace a new raw value on the same model', function (): void {
    $model = (new DtoCastModel())->setRawAttributes(['profile' => '{"external_name":"old"}'], true);
    $dto = $model->profile;
    $model->profile = ['external_name' => 'new'];

    expect(fn() => $model->profile = $dto)->toThrow(\UnexpectedValueException::class)
        ->and($model->profile->displayName)->toBe('new');
});

test('query log confirms only intended attributes are updated', function (): void {
    $id = app('db')->table('dto_cast_models')->insertGetId([
        'profile' => '{"external_name":"old","future":42}',
    ]);
    $model = DtoCastModel::query()->findOrFail($id);
    $dto = $model->profile;
    $connection = app('db')->connection();
    $connection->enableQueryLog();

    try {
        $connection->flushQueryLog();
        expect($model->save())->toBeTrue()
            ->and($connection->getQueryLog())->toBe([]);

        $model->note = 'changed';
        $model->save();
        $queries = $connection->getQueryLog();
        expect($queries)->toHaveCount(1)
            ->and($queries[0]['query'])->toContain('update', 'note')
            ->and($queries[0]['query'])->not->toContain('profile');

        $connection->flushQueryLog();
        $dto->displayName = 'first';
        $model->save();
        expect($connection->getQueryLog())->toHaveCount(1);

        $connection->flushQueryLog();
        $dto->displayName = 'second';
        $model->save();
        expect($connection->getQueryLog())->toHaveCount(1);

        $connection->flushQueryLog();
        $model->save();
        expect($connection->getQueryLog())->toBe([])
            ->and(json_decode($model->fresh()->getRawOriginal('profile'), true, flags: JSON_THROW_ON_ERROR))
            ->toEqual(['external_name' => 'second', 'future' => 42]);
    } finally {
        $connection->disableQueryLog();
        $connection->flushQueryLog();
    }
});

test('ambiguous mutation never reaches SQL', function (): void {
    $id = app('db')->table('dto_cast_models')->insertGetId([
        'entries' => '[{"value":"one","extra":1},{"value":"two","extra":2}]',
    ]);
    $model = DtoCastModel::query()->findOrFail($id);
    $entries = $model->entries;
    $entries->forget(0);
    $connection = app('db')->connection();
    $connection->enableQueryLog();

    try {
        $connection->flushQueryLog();
        expect(fn() => $model->save())->toThrow(\UnexpectedValueException::class)
            ->and($connection->getQueryLog())->toBe([]);
    } finally {
        $connection->disableQueryLog();
        $connection->flushQueryLog();
    }
});

test('failed database update does not lose dto mutation or unknown fields', function (): void {
    DtoCastModel::query()->create(['note' => 'taken']);
    $id = app('db')->table('dto_cast_models')->insertGetId([
        'note' => 'free',
        'profile' => '{"external_name":"old","future":42}',
    ]);
    $model = DtoCastModel::query()->findOrFail($id);
    $model->profile->displayName = 'new';
    $model->note = 'taken';

    expect(fn() => $model->save())->toThrow(\Illuminate\Database\QueryException::class);

    $model->note = 'available';
    $model->save();

    expect(json_decode($model->fresh()->getRawOriginal('profile'), true, flags: JSON_THROW_ON_ERROR))
        ->toEqual(['external_name' => 'new', 'future' => 42]);
});

test('cancelled save can be retried without losing unknown fields', function (): void {
    $id = app('db')->table('dto_cast_models')->insertGetId(['profile' => '{"external_name":"old","future":42}']);
    $model = DtoCastModel::query()->findOrFail($id);
    $model->profile->displayName = 'new';
    $cancel = true;
    DtoCastModel::saving(static function () use (&$cancel): bool {
        return !$cancel;
    });

    try {
        expect($model->save())->toBeFalse();
        $cancel = false;
        expect($model->save())->toBeTrue()
            ->and(json_decode($model->fresh()->getRawOriginal('profile'), true, flags: JSON_THROW_ON_ERROR))
            ->toEqual(['external_name' => 'new', 'future' => 42]);
    } finally {
        DtoCastModel::flushEventListeners();
    }
});

test('snapshot registry does not retain models or dto objects', function (): void {
    $property = new \ReflectionProperty(\Pepperfm\Ssd\Casts\DtoCast::class, 'states');
    gc_collect_cycles();
    $before = count($property->getValue() ?? []);
    $active = new \ReflectionProperty(\Pepperfm\Ssd\Casts\DtoCast::class, 'active');
    $activeBefore = count($active->getValue() ?? []);

    for ($i = 0; $i < 100; $i++) {
        $model = (new DtoCastModel())->setRawAttributes([
            'profile' => '{"external_name":"old","child":{"value":"nested","future":1}}',
        ], true);
        $dto = $model->profile;
        $modelReference = \WeakReference::create($model);
        $dtoReference = \WeakReference::create($dto);
        $childReference = \WeakReference::create($dto->child);
        $model->getAttributes();
        unset($model);
        expect($modelReference->get())->toBeNull();
        unset($dto);
        expect($dtoReference->get())->toBeNull()
            ->and($childReference->get())->toBeNull();
    }

    gc_collect_cycles();
    expect(count($property->getValue()))->toBe($before)
        ->and(count($active->getValue()))->toBe($activeBefore);
});

test('stored escaped strings and exact numeric tokens survive supported mutations', function (): void {
    $id = app('db')->table('dto_cast_models')->insertGetId([
        'profile' => '{"external_name":"old","extra":"a\\\b\"c","n":1.5}',
    ]);
    $model = DtoCastModel::query()->findOrFail($id);
    $model->profile->displayName = 'new';
    $model->save();

    expect(json_decode($model->fresh()->getRawOriginal('profile'), true, flags: JSON_THROW_ON_ERROR))
        ->toEqual(['external_name' => 'new', 'extra' => 'a\b"c', 'n' => 1.5]);
});

test('postgres integration uses an actual jsonb column', function (): void {
    if (getenv('SSD_TEST_PG_SOCKET') === false || getenv('SSD_TEST_PG_SOCKET') === '') {
        $this->markTestSkipped('Requires the isolated PostgreSQL test connection.');
    }

    expect(app('db')->connection()->getDriverName())->toBe('pgsql');

    $id = app('db')->table('dto_cast_models')->insertGetId([
        'profile' => '{"external_name":"old","n":9223372036854775808123}',
    ]);
    $type = app('db')->table('dto_cast_models')->where('id', $id)->selectRaw('pg_typeof(profile)::text as type')->first();
    $model = DtoCastModel::query()->findOrFail($id);
    $raw = $model->getRawOriginal('profile');

    expect($type->type)->toBe('jsonb')
        ->and($raw)->toContain('9223372036854775808123')
        ->and($model->profile->displayName)->toBe('old')
        ->and($model->getAttributes()['profile'])->toBe($raw);

    $model->profile->displayName = 'new';
    expect(fn() => $model->save())->toThrow(\UnexpectedValueException::class)
        ->and($model->fresh()->getRawOriginal('profile'))->toBe($raw);
});

test('array object identity changes cannot silently move unknown data', function (): void {
    $raw = '{"items":{"0":{"value":"same","label":null,"future":1},"1":{"value":"same","label":null,"future":2}}}';
    $model = (new \Pepperfm\Ssd\Tests\Fixtures\ArrayObjectCastModel())->setRawAttributes(['profile' => $raw], true);
    $dto = $model->profile;

    [$dto->items[0], $dto->items[1]] = [$dto->items[1], $dto->items[0]];

    expect(fn() => $model->getAttributes())->toThrow(\UnexpectedValueException::class);
});

test('stable array object item mutations preserve unknown fields', function (): void {
    $raw = '{"items":{"0":{"value":"old","label":null,"future":1}}}';
    $model = (new \Pepperfm\Ssd\Tests\Fixtures\ArrayObjectCastModel())->setRawAttributes(['profile' => $raw], true);

    $model->profile->items[0]->value = 'new';

    expect(json_decode($model->getAttributes()['profile'], true, flags: JSON_THROW_ON_ERROR))
        ->toBe(['items' => [['value' => 'new', 'label' => null, 'future' => 1]]]);
});

test('equivalent numeric spelling does not block unrelated mutations', function (string $number, float $expected): void {
    $raw = '{"external_name":"old","future":' . $number . '}';
    $model = (new DtoCastModel())->setRawAttributes(['profile' => $raw], true);

    expect($model->profile->displayName)->toBe('old')
        ->and($model->getAttributes()['profile'])->toBe($raw);

    $model->profile->displayName = 'new';

    expect(json_decode($model->getAttributes()['profile'], true, flags: JSON_THROW_ON_ERROR))
        ->toEqual(['external_name' => 'new', 'future' => $expected]);
})->with([
    ['1.50', 1.5],
    ['1e0', 1.0],
    ['15e-1', 1.5],
    ['-0.00', -0.0],
    ['0e10000000', 0.0],
]);

test('dirty comparison accepts equivalent decimal and exponent spellings', function (): void {
    $cast = ContractDto::castUsing([]);
    $model = new DtoCastModel();

    expect($cast->compare($model, 'profile', '{"x":1e0}', '{"x":1.0}'))->toBeTrue()
        ->and($cast->compare($model, 'profile', '{"x":1.50}', '{"x":1.5}'))->toBeTrue()
        ->and($cast->compare($model, 'profile', '{"x":1}', '{"x":1.0}'))->toBeFalse();
});

test('manually constructed dto can be reused after explicit replacement', function (): void {
    $model = new DtoCastModel();
    $dto = ContractDto::make(external_name: 'Ada');

    $model->profile = $dto;
    $model->profile = ContractDto::make(external_name: 'Grace');
    $model->profile = $dto;

    expect($model->profile)->toBe($dto)
        ->and($model->profile->displayName)->toBe('Ada');

    $model->profile = null;
    $model->profile = $dto;
    expect($model->profile)->toBe($dto);

    $model->profile = ['external_name' => 'another'];
    $model->profile = $dto;
    expect($model->profile)->toBe($dto);
});

test('a live manually assigned cast cache cannot overwrite raw reset data', function (): void {
    $model = new DtoCastModel();
    $model->profile = ContractDto::make(external_name: 'old');
    $raw = '{"external_name":"new","future":42}';

    expect(fn() => $model->setRawAttributes(['profile' => $raw], true))->toThrow(\UnexpectedValueException::class);

    $model->setRawAttributes(['profile' => $raw])->syncOriginal();
    expect($model->profile->displayName)->toBe('new')
        ->and($model->getAttributes()['profile'])->toBe($raw);
});

test('numeric object collection keys retain the original json shape during item mutation', function (string $raw): void {
    $id = app('db')->table('dto_cast_models')->insertGetId(['entries' => $raw]);
    $model = DtoCastModel::query()->findOrFail($id);
    $model->entries[0]->value = 'updated';
    $model->save();

    $stored = json_decode($model->fresh()->getRawOriginal('entries'), flags: JSON_THROW_ON_ERROR);
    $original = json_decode($raw, flags: JSON_THROW_ON_ERROR);

    $original->{'0'}->value = 'updated';

    expect($stored)->toBeInstanceOf(\stdClass::class)
        ->and($stored)->toEqual($original)
        ->and($model->isDirty('entries'))->toBeFalse()
        ->and($model->fresh()->entries[0]->value)->toBe('updated');
})->with([
    '{"0":{"value":"old","extra":42}}',
    '{"0":{"value":"old","label":null},"1":{"value":"second","label":null}}',
    '{"0":{"value":"old","extra":42},"1":{"value":"second","extra":43}}',
]);

test('numeric object collection shape does not allow ambiguous item reordering', function (): void {
    $raw = '{"0":{"value":"same","extra":1},"1":{"value":"same","extra":2}}';
    $model = (new DtoCastModel())->setRawAttributes(['entries' => $raw], true);
    $entries = $model->entries;
    [$entries[0], $entries[1]] = [$entries[1], $entries[0]];

    expect(fn() => $model->getAttributes())->toThrow(\UnexpectedValueException::class);
});

test('ambiguous reuse after cache invalidation requires a fresh dto or a new getter', function (string $reset): void {
    $original = '{"external_name":"original","future":42}';
    $model = (new DtoCastModel())->setRawAttributes(['profile' => $original], true);
    $dto = ContractDto::make(external_name: 'assigned');
    $model->profile = $dto;

    match ($reset) {
        'unset' => $model->offsetUnset('profile'),
        'discard' => $model->discardChanges(),
        'raw' => $model->setRawAttributes(['profile' => $original]),
    };

    $before = $model->getAttributes();

    expect(fn() => $model->profile = $dto)->toThrow(\UnexpectedValueException::class)
        ->and($model->getAttributes())->toBe($before);

    // A getter establishes the currently active value after invalidation.
    $model->profile;
    $model->profile = $dto;

    expect($model->profile)->toBe($dto)
        ->and($model->profile->displayName)->toBe('assigned');
})->with(['unset', 'discard', 'raw']);

test('shallow clone rejects stale dto cache during raw reset regardless of provenance or target', function (bool $hydrated, array $attributes): void {
    $original = '{"external_name":"old","future":1}';
    $model = new DtoCastModel();

    if ($hydrated) {
        $model->setRawAttributes(['profile' => $original], true);
        $dto = $model->profile;
    } else {
        $dto = ContractDto::make(external_name: 'old');
        $model->profile = $dto;
    }

    $before = $model->getAttributes();
    $clone = clone $model;

    expect(fn() => $clone->setRawAttributes($attributes, true))->toThrow(\UnexpectedValueException::class)
        ->and($model->getAttributes())->toBe($before)
        ->and($model->profile)->toBe($dto);

    // Laravel clears its cache only after syncing. Recover by clearing it first.
    $clone->setRawAttributes($attributes)->syncOriginal();

    expect($clone->getAttributes())->toBe($attributes)
        ->and($clone->getRawOriginal())->toBe($attributes)
        ->and($model->getAttributes())->toBe($before);
})->with([
    'assigned to json' => [false, ['profile' => '{"external_name":"new","future":42}']],
    'assigned to null' => [false, ['profile' => null]],
    'assigned to missing' => [false, []],
    'hydrated to json' => [true, ['profile' => '{"external_name":"new","future":42}']],
    'hydrated to null' => [true, ['profile' => null]],
    'hydrated to missing' => [true, []],
]);

test('previously used dto without matching provenance cannot overwrite another model', function (): void {
    $source = new DtoCastModel();
    $dto = ContractDto::make(external_name: 'old');
    $source->profile = $dto;

    $target = (new DtoCastModel())->setRawAttributes([
        'profile' => '{"external_name":"new","future":42}',
    ], true);
    $before = $target->getAttributes();

    expect(fn() => $target->profile = $dto)->toThrow(\UnexpectedValueException::class)
        ->and($target->getAttributes())->toBe($before);

    $target->profile = ContractDto::make($dto->toArray());

    expect($target->profile->displayName)->toBe('old')
        ->and($source->profile)->toBe($dto);
});

test('backed enums round trip through single and collection casts preserving unknown fields', function (): void {
    $raw = '{"external_status":"active","priority":0,"future":42}';
    $entries = '[{"external_status":"active","priority":0,"future":43}]';
    $id = app('db')->table('dto_cast_models')->insertGetId(['profile' => $raw, 'entries' => $entries]);
    $model = \Pepperfm\Ssd\Tests\Fixtures\EnumCastModel::query()->findOrFail($id);
    $before = $model->getRawOriginal();

    expect($model->profile->status)->toBe(\Pepperfm\Ssd\Tests\Fixtures\StringStatus::Active)
        ->and($model->entries[0]->priority)->toBe(\Pepperfm\Ssd\Tests\Fixtures\IntStatus::Pending)
        ->and($model->getAttributes())->toBe($before);

    $model->profile->status = \Pepperfm\Ssd\Tests\Fixtures\StringStatus::Disabled;
    $model->entries[0]->priority = \Pepperfm\Ssd\Tests\Fixtures\IntStatus::Ready;
    $model->save();

    $fresh = $model->fresh();
    expect($fresh->profile->status)->toBe(\Pepperfm\Ssd\Tests\Fixtures\StringStatus::Disabled)
        ->and($fresh->entries[0]->priority)->toBe(\Pepperfm\Ssd\Tests\Fixtures\IntStatus::Ready)
        ->and(json_decode($fresh->getRawOriginal('profile'), true, flags: JSON_THROW_ON_ERROR))->toEqual(['external_status' => 'disabled', 'priority' => 0, 'future' => 42])
        ->and(json_decode($fresh->getRawOriginal('entries'), true, flags: JSON_THROW_ON_ERROR))->toEqual([['external_status' => 'active', 'priority' => 1, 'future' => 43]]);
});

test('array iterator mutations preserve original json shape and unknown fields', function (string $raw): void {
    $model = (new DtoCastModel())->mergeCasts([
        'profile' => \Pepperfm\Ssd\Tests\Fixtures\ArrayIteratorIterableDto::class,
    ])->setRawAttributes(['profile' => $raw], true);

    expect($model->profile->items)->toBeInstanceOf(\ArrayIterator::class)
        ->and($model->getAttributes()['profile'])->toBe($raw);

    $model->profile->items[0]->value = 'new';

    $expected = json_decode($raw, flags: JSON_THROW_ON_ERROR);
    if (is_array($expected->items)) {
        $expected->items[0]->value = 'new';
    } else {
        $expected->items->{'0'}->value = 'new';
    }

    expect(json_decode($model->getAttributes()['profile'], flags: JSON_THROW_ON_ERROR))->toEqual($expected);
})->with([
    '{"items":[{"value":"old","future":42}]}',
    '{"items":{"0":{"value":"old","future":42}}}',
]);

test('array iterator equal projection reordering fails closed', function (): void {
    $raw = '{"items":[{"value":"same","future":1},{"value":"same","future":2}]}';
    $model = (new DtoCastModel())->mergeCasts([
        'profile' => \Pepperfm\Ssd\Tests\Fixtures\ArrayIteratorIterableDto::class,
    ])->setRawAttributes(['profile' => $raw], true);
    $items = $model->profile->items;
    [$items[0], $items[1]] = [$items[1], $items[0]];

    expect(fn() => $model->getAttributes())->toThrow(\UnexpectedValueException::class);
});
