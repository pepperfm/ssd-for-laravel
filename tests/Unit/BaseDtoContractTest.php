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

test('constructor and make accept equivalent object and iterable payloads', function (): void {
    $payload = ['value' => 'example', 'ignored' => true];
    foreach ([$payload, (object) $payload, collect($payload), new \ArrayIterator($payload)] as $input) {
        expect(ContractChildDto::make($input)->toArray())->toBe(['value' => 'example', 'label' => null])
            ->and((new ContractChildDto($input))->toArray())->toBe(['value' => 'example', 'label' => null]);
    }

    expect(ContractChildDto::make(null)->toArray())->toBe(['label' => null])
        ->and(ContractChildDto::make(42)->toArray())->toBe(['label' => null]);
});

test('existing nested dto and collect preserve the independent copy contract', function (): void {
    $child = ContractChildDto::make(value: 'original');
    $parent = ContractDto::make(child: $child);
    $fromArray = ContractChildDto::collect(['key' => $child]);
    $fromCollection = ContractChildDto::collect(collect(['key' => $child]));

    expect($parent->child)->not->toBe($child)
        ->and($fromArray['key'])->not->toBe($child)
        ->and($fromCollection['key'])->not->toBe($child);

    $parent->child->value = 'changed';
    $fromArray['key']->value = 'changed';

    expect($child->value)->toBe('original')
        ->and($fromCollection['key']->value)->toBe('original');
});

test('array object and arbitrary value object public representations remain compatible', function (): void {
    $dto = ArrayObjectIterableDto::make(items: ['key' => ['value' => 'value']]);
    $value = ValueObjectIterableDto::make(items: ['value']);

    expect($dto->toArray()['items'])->toBe($dto->items)
        ->and($value->toArray()['items'][0])->toBe($value->items[0]);
});

test('dnf types are rejected rather than silently ignoring intersections', function (): void {
    $dto = new class extends \Pepperfm\Ssd\BaseDto {
        public (\Countable&\Iterator)|string $value;
    };
})->throws(\LogicException::class, 'unsupported intersection');

test('iterable metadata rejects incompatible builtin property types', function (): void {
    $dto = new class extends \Pepperfm\Ssd\BaseDto {
        #[\Pepperfm\Ssd\Attributes\ToIterable(\Pepperfm\Ssd\Attributes\ToIterable::ARRAY)]
        public string $items;
    };
})->throws(\LogicException::class, 'ToIterable');

test('iterable metadata accepts array or traversable compatible declarations', function (): void {
    $dto = new class (items: ['key' => 'value']) extends \Pepperfm\Ssd\BaseDto {
        #[\Pepperfm\Ssd\Attributes\ToIterable(\Pepperfm\Ssd\Attributes\ToIterable::ARRAY)]
        public iterable $items;
    };

    expect($dto->items)->toBe(['key' => 'value']);
});

test('self and parent property types resolve against the declaring class', function (): void {
    $dto = new class (child: ['value' => 'nested']) extends ContractChildDto {
        public parent $child;
    };

    expect($dto->child)->toBeInstanceOf(ContractChildDto::class)
        ->and($dto->child->value)->toBe('nested');
});

test('backed enums hydrate and round trip without losing keys or cases', function (): void {
    $payload = ['external_status' => 'active', 'priority' => 1, 'priorities' => ['a' => 0, 'b' => 1]];
    foreach ([\Pepperfm\Ssd\Tests\Fixtures\EnumDto::make($payload), new \Pepperfm\Ssd\Tests\Fixtures\EnumDto($payload)] as $dto) {
        expect($dto->status)->toBe(\Pepperfm\Ssd\Tests\Fixtures\StringStatus::Active)
            ->and($dto->priority)->toBe(\Pepperfm\Ssd\Tests\Fixtures\IntStatus::Ready)
            ->and($dto->priorities)->toBe(['a' => \Pepperfm\Ssd\Tests\Fixtures\IntStatus::Pending, 'b' => \Pepperfm\Ssd\Tests\Fixtures\IntStatus::Ready])
            ->and(json_decode(json_encode($dto, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR))->toBe($payload);
    }

    $dto = \Pepperfm\Ssd\Tests\Fixtures\EnumDto::make(
        status: \Pepperfm\Ssd\Tests\Fixtures\StringStatus::Disabled,
        priority: null,
        priorities: [\Pepperfm\Ssd\Tests\Fixtures\IntStatus::Ready],
    );

    expect($dto->status)->toBe(\Pepperfm\Ssd\Tests\Fixtures\StringStatus::Disabled)
        ->and($dto->priority)->toBeNull()
        ->and($dto->priorities[0])->toBe(\Pepperfm\Ssd\Tests\Fixtures\IntStatus::Ready);
});

test('invalid enum backing values and types are not coerced', function (array $payload, string $exception): void {
    expect(fn() => \Pepperfm\Ssd\Tests\Fixtures\EnumDto::make($payload))->toThrow($exception);
})->with([
    [['status' => 'unknown'], \ValueError::class],
    [['status' => 1], \TypeError::class],
    [['priority' => '1'], \TypeError::class],
    [['priority' => 5], \ValueError::class],
    [['priorities' => [5]], \ValueError::class],
]);

test('typed arrayable interfaces retain instances while concrete collections remain independent', function (): void {
    $collection = collect(['key' => 'value']);
    $dto = new class (contract: $collection, concrete: $collection) extends \Pepperfm\Ssd\BaseDto {
        public \Illuminate\Contracts\Support\Arrayable $contract;

        public \Illuminate\Support\Collection $concrete;
    };

    expect($dto->contract)->toBe($collection)
        ->and($dto->concrete)->not->toBe($collection)
        ->and($dto->concrete->all())->toBe($collection->all());

    $dto->concrete->put('key', 'changed');
    expect($collection->get('key'))->toBe('value');
});

test('abstract dto properties accept concrete instances without guessing a subtype', function (): void {
    $child = ContractChildDto::make(value: 'concrete');
    $dto = new class (child: $child) extends \Pepperfm\Ssd\BaseDto {
        public \Pepperfm\Ssd\BaseDto $child;
    };

    expect($dto->child)->toBe($child);
    expect(fn() => $dto::make(child: ['value' => 'missing type']))->toThrow(\UnexpectedValueException::class);
});

test('self types hydrate the declaring dto class', function (): void {
    $dto = new class (child: ['value' => 'nested']) extends ContractChildDto {
        public ?self $child = null;
    };

    expect($dto->child)->toBeInstanceOf($dto::class)
        ->and($dto->child->value)->toBe('nested');
});

test('iterable collection constructor must accept an array payload', function (): void {
    new class extends \Pepperfm\Ssd\BaseDto {
        #[\Pepperfm\Ssd\Attributes\ToIterable(\SplFixedArray::class)]
        public \SplFixedArray $items;
    };
})->throws(\LogicException::class, 'instantiable from an array');

test('ready enumerable containers still convert iterable item types', function (): void {
    $dto = ArrayObjectIterableDto::make(items: new \ArrayObject(['key' => ['value' => 'nested']]));

    expect($dto->items['key'])->toBeInstanceOf(ContractChildDto::class)
        ->and($dto->items['key']->value)->toBe('nested');
});

test('nested arrays from arrayable containers are normalized recursively', function (): void {
    $dto = new class extends \Pepperfm\Ssd\BaseDto {
        public \Illuminate\Support\Collection $items;
    };
    $dto->items = collect(['key' => ['child' => ContractChildDto::make(value: 'nested')]]);

    expect($dto->toArray())->toBe(['items' => ['key' => ['child' => ['value' => 'nested', 'label' => null]]]]);
});

test('one shot iterator inputs are consumed once during hydration', function (): void {
    $input = (static function (): \Generator {
        yield 'key' => ['value' => 'nested'];
    })();

    $dto = ArrayObjectIterableDto::make(items: $input);

    expect($dto->items['key']->value)->toBe('nested')
        ->and(json_decode(json_encode($dto, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR))
        ->toBe(['items' => ['key' => ['value' => 'nested', 'label' => null]]]);
});

test('recursive dto graphs fail and the dto remains usable afterwards', function (): void {
    $dto = new class extends \Pepperfm\Ssd\BaseDto {
        public ?self $child = null;
    };
    $dto->child = $dto;

    expect(fn() => $dto->toArray())->toThrow(\UnexpectedValueException::class, 'Recursive');
    $dto->child = null;

    expect($dto->toArray())->toBe(['child' => null]);
});

test('recursive native arrays fail before exhausting the stack', function (): void {
    $dto = new class extends \Pepperfm\Ssd\BaseDto {
        public array $items = [];
    };
    $items = [];
    $items['self'] = &$items;
    $dto->items = $items;

    expect(fn() => $dto->toArray())->toThrow(\UnexpectedValueException::class);
    $dto->items = ['key' => 'value'];

    expect($dto->toArray())->toBe(['items' => ['key' => 'value']]);
});

test('recursive standard collections fail without exhausting the stack', function (): void {
    $dto = new class extends \Pepperfm\Ssd\BaseDto {
        public \Illuminate\Support\Collection $items;
    };
    $dto->items = collect();
    $dto->items->push($dto->items);

    expect(fn() => $dto->toArray())->toThrow(\UnexpectedValueException::class);
    $dto->items = collect(['value']);

    expect($dto->toArray())->toBe(['items' => ['value']]);
});

test('serialization guard does not reserve a consumer property name', function (): void {
    $text = new class (serializing: 'yes') extends \Pepperfm\Ssd\BaseDto {
        public string $serializing;
    };
    $flag = new class (serializing: true) extends \Pepperfm\Ssd\BaseDto {
        public bool $serializing = false;
    };

    expect($text->toArray())->toBe(['serializing' => 'yes'])
        ->and($text->toArray())->toBe(['serializing' => 'yes'])
        ->and($flag->toArray())->toBe(['serializing' => true])
        ->and($flag->serializing)->toBeTrue();
});

test('iterable interfaces retain compatible elements from native and enumerable containers', function (string $container): void {
    $child = ContractChildDto::make(value: 'existing');
    $items = ['key' => $child];
    $input = match ($container) {
        'array' => $items,
        'collection' => collect($items),
        'iterator' => new \ArrayIterator($items),
        'generator' => (static function () use ($items): \Generator { yield from $items; })(),
    };

    $dto = new class (items: $input) extends \Pepperfm\Ssd\BaseDto {
        #[\Pepperfm\Ssd\Attributes\ToIterable(\Pepperfm\Ssd\Attributes\ToIterable::ARRAY, \Illuminate\Contracts\Support\Arrayable::class)]
        public array $items;
    };

    expect($dto->items)->toBe($items)
        ->and($dto->items['key'])->toBe($child);
    expect(fn() => $dto::make(items: collect(['invalid' => ['value' => 'payload']])))->toThrow(\UnexpectedValueException::class);
})->with(['array', 'collection', 'iterator', 'generator']);

test('iterable abstract dto declarations accept concrete instances but never guess a subtype', function (): void {
    $child = ContractChildDto::make(value: 'existing');
    $dto = new class (items: collect(['key' => $child])) extends \Pepperfm\Ssd\BaseDto {
        #[\Pepperfm\Ssd\Attributes\ToIterable(\Pepperfm\Ssd\Attributes\ToIterable::ARRAY, \Pepperfm\Ssd\BaseDto::class)]
        public array $items;
    };

    expect($dto->items['key'])->toBe($child);
    expect(fn() => $dto::make(items: [['value' => 'payload']]))->toThrow(\UnexpectedValueException::class);
});

test('concrete iterable dto items retain the previous collection and array copy contracts', function (): void {
    $child = ContractChildDto::make(value: 'existing');
    $collection = collect(['key' => $child]);
    $dto = new class (items: $collection) extends \Pepperfm\Ssd\BaseDto {
        #[\Pepperfm\Ssd\Attributes\ToIterable(\Illuminate\Support\Collection::class, ContractChildDto::class)]
        public \Illuminate\Support\Collection $items;
    };

    expect($dto->items)->not->toBe($collection)
        ->and($dto->items['key'])->not->toBe($child);
    $dto->items['key']->value = 'changed';
    expect($child->value)->toBe('existing')
        ->and($dto::make(items: ['key' => $child])->items['key'])->toBe($child);
});

test('collection payload preserves compatible interface and abstract dto instances', function (): void {
    $child = ContractChildDto::make(value: 'existing');
    $items = collect(['key' => $child]);
    $dto = new class extends \Pepperfm\Ssd\BaseDto {
        #[\Pepperfm\Ssd\Attributes\MapName('external_contract')]
        public \Illuminate\Contracts\Support\Arrayable $contract;

        public \Pepperfm\Ssd\BaseDto $abstractChild;

        #[\Pepperfm\Ssd\Attributes\ToIterable(\Pepperfm\Ssd\Attributes\ToIterable::ARRAY, \Illuminate\Contracts\Support\Arrayable::class)]
        public array $items;

        #[\Pepperfm\Ssd\Attributes\ToIterable(\Pepperfm\Ssd\Attributes\ToIterable::ARRAY, \Pepperfm\Ssd\BaseDto::class)]
        public array $abstractItems;
    };

    $payload = [
        'external_contract' => $child,
        'abstract_child' => $child,
        'items' => $items,
        'abstract_items' => $items,
    ];
    $class = $dto::class;

    foreach ([$class::make(collect($payload)), new $class(collect($payload))] as $result) {
        expect($result->contract)->toBe($child)
            ->and($result->abstractChild)->toBe($child)
            ->and($result->items)->toBe(['key' => $child])
            ->and($result->abstractItems)->toBe(['key' => $child]);
    }
});

test('collection payload preserves established normalization and copy semantics for other properties', function (): void {
    $child = ContractChildDto::make(value: 'existing');
    $items = collect(['key' => $child]);
    $dto = new class extends \Pepperfm\Ssd\BaseDto {
        public ContractChildDto $child;

        public \Illuminate\Support\Collection $concrete;

        #[\Pepperfm\Ssd\Attributes\ToIterable(\Illuminate\Support\Collection::class, ContractChildDto::class)]
        public \Illuminate\Support\Collection $typedItems;

        public mixed $mixedValue;

        public array $plainArray;
    };

    $payload = collect([
        'child' => $child,
        'concrete' => $items,
        'typed_items' => $items,
        'mixed_value' => $child,
        'plain_array' => $items,
    ]);
    $class = $dto::class;

    foreach ([$class::make($payload), new $class($payload)] as $result) {
        expect($result->child)->not->toBe($child)
            ->and($result->concrete)->not->toBe($items)
            ->and($result->concrete->all())->toBe(['key' => $child->toArray()])
            ->and($result->typedItems['key'])->not->toBe($child)
            ->and($result->mixedValue)->toBe($child->toArray())
            ->and($result->plainArray)->toBe(['key' => $child->toArray()]);
    }
});

test('custom collection payloads retain their own arrayable representation', function (): void {
    $payload = new class (['value' => 'raw']) extends \Illuminate\Support\Collection {
        public function toArray(): array
        {
            return ['value' => 'custom'];
        }
    };

    expect(ContractChildDto::make($payload)->value)->toBe('custom')
        ->and((new ContractChildDto($payload))->value)->toBe('custom');
});
