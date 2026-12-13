<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Pepperfm\Ssd\Tests\Fixtures\ContractChildDto;
use Pepperfm\Ssd\Tests\Fixtures\ContractDto;
use Pepperfm\Ssd\Tests\Fixtures\DtoCastModel;

beforeEach(function (): void {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    app('db')->connection()->getSchemaBuilder()->create('dto_cast_models', function (Blueprint $table): void {
        $table->id();
        $table->json('profile')->nullable();
        $table->json('entries')->nullable();
    });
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
