<?php

declare(strict_types=1);

use Pepperfm\Ssd\Tests\Fixtures\ArrayObjectIterableDto;
use Pepperfm\Ssd\Tests\Fixtures\ContractChildDto;
use Pepperfm\Ssd\Tests\Fixtures\ContractDto;
use Pepperfm\Ssd\Tests\Fixtures\AliasCollisionDto;
use Pepperfm\Ssd\Tests\Fixtures\InvalidIterableCollectionDto;
use Pepperfm\Ssd\Tests\Fixtures\InvalidIterableItemDto;
use Pepperfm\Ssd\Tests\Fixtures\IterableValueObject;
use Pepperfm\Ssd\Tests\Fixtures\LegacyIterableDeclarationDto;
use Pepperfm\Ssd\Tests\Fixtures\MagicSetterDto;
use Pepperfm\Ssd\Tests\Fixtures\NullableUnionDto;
use Pepperfm\Ssd\Tests\Fixtures\RawIterableDto;
use Pepperfm\Ssd\Tests\Fixtures\ScalarUnionDto;
use Pepperfm\Ssd\Tests\Fixtures\UnsupportedUnionDto;
use Pepperfm\Ssd\Tests\Fixtures\ValueObjectIterableDto;

test('it maps aliases and serializes nested dto values', function (): void {
    $dto = ContractDto::make([
        'external_name' => 'Ada',
        'required' => 'present',
        'child' => ['value' => 'nested'],
        'items' => [
            ['value' => 'first'],
            ['value' => 'second', 'label' => 'visible'],
        ],
        'ignored' => 'value',
    ]);

    expect($dto->displayName)->toBe('Ada')
        ->and($dto->external_name)->toBe('Ada')
        ->and($dto->child)->toBeInstanceOf(ContractChildDto::class)
        ->and($dto->items[0])->toBeInstanceOf(ContractChildDto::class)
        ->and($dto->jsonSerialize())->toBe([
            'external_name' => 'Ada',
            'required' => 'present',
            'nullable' => null,
            'child' => [
                'value' => 'nested',
                'label' => null,
            ],
            'items' => [
                [
                    'value' => 'first',
                    'label' => null,
                ],
                [
                    'value' => 'second',
                    'label' => 'visible',
                ],
            ],
        ])
        ->and($dto->toArray())->not->toHaveKey('ignored');
});

test('it supports only and except with multiple keys', function (): void {
    $dto = ContractDto::make([
        'external_name' => 'Ada',
        'required' => 'present',
        'child' => ['value' => 'nested'],
        'items' => [['value' => 'first']],
    ]);

    expect($dto->only('external_name', 'required'))->toBe([
        'external_name' => 'Ada',
        'required' => 'present',
    ])
        ->and($dto->except('child', 'items', 'nullable'))->toBe([
            'external_name' => 'Ada',
            'required' => 'present',
        ]);
});

test('it normalizes arrayable traversable and single named inputs', function (): void {
    $fromArrayable = ContractChildDto::make(collect(['value' => 'from arrayable']));
    $fromTraversable = ContractChildDto::make(new ArrayObject(['value' => 'from traversable']));
    $fromSingleNamedArgument = ContractChildDto::make(value: 'from named argument');

    expect($fromArrayable->value)->toBe('from arrayable')
        ->and($fromTraversable->value)->toBe('from traversable')
        ->and($fromSingleNamedArgument->value)->toBe('from named argument');
});

test('it returns null when a resolved magic property is uninitialized', function (): void {
    $dto = ContractDto::make([
        'required' => 'present',
        'child' => ['value' => 'nested'],
    ]);

    expect($dto->external_name)->toBeNull();
});

test('it assigns resolved magic properties through the dto conversion pipeline', function (): void {
    $dto = MagicSetterDto::make();

    $dto->child_payload = ['value' => 'nested'];
    $dto->item_payloads = [
        ['value' => 'first'],
        ['value' => 'second'],
    ];

    expect($dto->child)->toBeInstanceOf(ContractChildDto::class)
        ->and($dto->child->value)->toBe('nested')
        ->and($dto->items[0])->toBeInstanceOf(ContractChildDto::class)
        ->and($dto->items[0]->value)->toBe('first')
        ->and($dto->items[1]->value)->toBe('second');
});

test('it rejects unresolved magic property assignment', function (): void {
    $dto = MagicSetterDto::make();

    expect(fn() => $dto->missing_payload = 'value')
        ->toThrow(OutOfBoundsException::class);
});

test('it resolves isset through magic property aliases', function (): void {
    $dto = ContractDto::make([
        'external_name' => 'Ada',
        'required' => 'present',
        'child' => ['value' => 'nested'],
    ]);
    $nullable = ContractDto::make([
        'external_name' => 'Ada',
        'required' => 'present',
        'nullable' => null,
        'child' => ['value' => 'nested'],
    ]);
    $uninitialized = ContractDto::make([
        'required' => 'present',
        'child' => ['value' => 'nested'],
    ]);

    expect(isset($dto->external_name))->toBeTrue()
        ->and(isset($dto->displayName))->toBeTrue()
        ->and(isset($nullable->nullable))->toBeFalse()
        ->and(isset($uninitialized->external_name))->toBeFalse()
        ->and(isset($dto->missing))->toBeFalse();
});

test('it collects traversable inputs into dto instances', function (): void {
    $collection = ContractChildDto::collect(new ArrayIterator([
        'first' => ['value' => 'one'],
        'second' => ['value' => 'two'],
    ]));

    expect($collection)->toHaveKeys(['first', 'second'])
        ->and($collection->get('first'))->toBeInstanceOf(ContractChildDto::class)
        ->and($collection->get('first')->value)->toBe('one')
        ->and($collection->get('second')->value)->toBe('two');
});

test('it casts iterable values into the configured collection type', function (): void {
    $dto = ArrayObjectIterableDto::make(items: [
        ['value' => 'first'],
        ['value' => 'second'],
    ]);

    expect($dto->items)->toBeInstanceOf(ArrayObject::class)
        ->and($dto->items[0])->toBeInstanceOf(ContractChildDto::class)
        ->and($dto->items[0]->value)->toBe('first')
        ->and($dto->items[1])->toBeInstanceOf(ContractChildDto::class)
        ->and($dto->items[1]->value)->toBe('second');
});

test('it keeps iterable items raw when no item type is configured', function (): void {
    $dto = RawIterableDto::make(items: [
        ['value' => 'first'],
        ['value' => 'second'],
    ]);

    expect($dto->items)->toBeArray()
        ->and($dto->items[0])->toBe(['value' => 'first'])
        ->and($dto->items[1])->toBe(['value' => 'second']);
});

test('it casts iterable items into non dto value objects', function (): void {
    $dto = ValueObjectIterableDto::make(items: ['first', 'second']);

    expect($dto->items[0])->toBeInstanceOf(IterableValueObject::class)
        ->and($dto->items[0]->value)->toBe('first')
        ->and($dto->items[1])->toBeInstanceOf(IterableValueObject::class)
        ->and($dto->items[1]->value)->toBe('second');
});

test('it supports builtin unions and nullable dto unions', function (): void {
    $scalar = ScalarUnionDto::make(value: 42);
    $nullable = NullableUnionDto::make(child: ['value' => 'nested']);

    expect($scalar->value)->toBe(42)
        ->and($nullable->child)->toBeInstanceOf(ContractChildDto::class)
        ->and($nullable->child->value)->toBe('nested')
        ->and(NullableUnionDto::make(child: null)->child)->toBeNull();
});

test('it rejects ambiguous union declarations', function (): void {
    expect(fn() => UnsupportedUnionDto::make(child: ['value' => 'nested']))
        ->toThrow(LogicException::class, 'unsupported union type');
});

test('it rejects ambiguous aliases', function (): void {
    expect(fn() => AliasCollisionDto::make(foo_bar: 'value'))
        ->toThrow(LogicException::class, 'ambiguous');
});

test('it rejects invalid iterable attribute configuration', function (): void {
    expect(fn() => InvalidIterableItemDto::make(items: []))
        ->toThrow(LogicException::class, 'invalid ToIterable item type')
        ->and(fn() => InvalidIterableCollectionDto::make(items: []))
        ->toThrow(LogicException::class, 'invalid ToIterable collection type')
        ->and(fn() => LegacyIterableDeclarationDto::make(items: []))
        ->toThrow(LogicException::class, 'unsupported ToIterable collection type');
});

test('it throws when a magic property cannot be resolved', function (): void {
    $dto = ContractChildDto::make(value: 'available');

    expect(fn() => $dto->missing)->toThrow(OutOfBoundsException::class);
});

test('it maps only public instance properties without leaking internal state', function (): void {
    $payload = [
        'value' => 'inherited',
        'version' => 'ignored',
        'secret' => 'ignored',
        'internalName' => 'visible alias',
        'read_only_value' => 'readonly',
    ];

    foreach ([\Pepperfm\Ssd\Tests\Fixtures\NonPayloadPropertiesDto::make($payload), new \Pepperfm\Ssd\Tests\Fixtures\NonPayloadPropertiesDto($payload)] as $dto) {
        expect($dto->toArray())->toBe([
            'internalName' => 'visible alias',
            'readOnlyValue' => 'readonly',
            'value' => 'inherited',
            'label' => null,
        ])->and($dto->internalName)->toBe('visible alias')
            ->and(isset($dto->secret))->toBeFalse()
            ->and(isset($dto->uninitialized_value))->toBeFalse()
            ->and(fn() => $dto->secret)->toThrow(\OutOfBoundsException::class)
            ->and(fn() => $dto->secret = 'ignored')->toThrow(\OutOfBoundsException::class);
    }

    expect(\Pepperfm\Ssd\Tests\Fixtures\NonPayloadPropertiesDto::$version)->toBe('internal');
});
