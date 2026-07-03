<?php

declare(strict_types=1);

use Pepperfm\Ssd\Tests\Fixtures\ContractChildDto;
use Pepperfm\Ssd\Tests\Fixtures\ContractDto;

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

test('it throws when a magic property cannot be resolved', function (): void {
    $dto = ContractChildDto::make(value: 'available');

    expect(fn() => $dto->missing)->toThrow(OutOfBoundsException::class);
});
