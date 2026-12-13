# Simple Slim DTO

[![Latest Version on Packagist](https://img.shields.io/packagist/v/pepperfm/ssd-for-laravel.svg?style=flat-square)](https://packagist.org/packages/pepperfm/ssd-for-laravel)
[![Total Downloads on Packagist](https://img.shields.io/packagist/dt/pepperfm/ssd-for-laravel.svg?style=flat-square)](https://packagist.org/packages/pepperfm/ssd-for-laravel)
![GitHub Actions](https://github.com/pepperfm/ssd-for-laravel/actions/workflows/main.yml/badge.svg)

Simple Slim DTO helps you describe small DTO classes for Laravel responses, array payloads, and typed data wrappers.

The package maps array-like input into public typed properties, supports snake_case and camelCase keys,
casts nested DTOs, converts iterable items, and serializes DTOs back to arrays or JSON.

> [!TIP]
> <a href="https://docs.pepperfm.com/simple-slim-dto" target="_blank">Full Package Description</a>

## Requirements

- PHP `^8.5` (PHP 8.4 users can stay on SSD 1.1.1).
- The consuming project must provide the Illuminate runtime (contracts, support, and Eloquent database components). Laravel 13 is verified; standalone PHP without Illuminate is not supported. The package does not pin an additional Illuminate major in Composer.

## Installation

```bash
composer require pepperfm/ssd-for-laravel
```

## Basic Usage

Extend `BaseDto` and describe the payload with public typed properties.

```php
use Pepperfm\Ssd\BaseDto;

class ResponseWrapperDto extends BaseDto
{
    public array $data;

    public LinksDto $links;

    public MetaDto $meta;
}
```

Create DTOs from arrays, objects, `Arrayable`, `Traversable`, or named arguments.

```php
$dto = ResponseWrapperDto::make([
    'data' => $response['data'],
    'links' => $response['links'],
    'meta' => $response['meta'],
]);
```

```php
$dto = new ResponseWrapperDto(
    data: $response['data'],
    links: $response['links'],
    meta: $response['meta'],
);
```

Nested DTO properties are cast automatically.

```php
use Pepperfm\Ssd\BaseDto;

class LinksDto extends BaseDto
{
    public ?string $first = null;

    public ?string $last = null;

    public ?string $prev = null;

    public ?string $next = null;
}

class MetaDto extends BaseDto
{
    public int $currentPage;

    public int $total;
}
```

## Iterable Casting

Use `ToIterable` when a property contains a list of items.

The first argument is the collection type. Use `ToIterable::ARRAY` for a native array.
The second argument is optional and defines the item type.

```php
use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class ResponseDataDto extends BaseDto
{
    public string $id;

    public string $name;
}

class ResponseWrapperDto extends BaseDto
{
    #[ToIterable(ToIterable::ARRAY, ResponseDataDto::class)]
    public array $data = [];
}
```

```php
/** @var array<array-key, ResponseDataDto> $items */
$items = $dto->data;
```

For Laravel collections, pass the collection class as the first argument.

```php
use Illuminate\Support\Collection;
use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class ResponseWrapperDto extends BaseDto
{
    #[ToIterable(Collection::class, ResponseDataDto::class)]
    public Collection $data;
}
```

```php
/** @var Collection<array-key, ResponseDataDto> $items */
$items = $dto->data;
```

If the item type is omitted, iterable items are kept as-is.

```php
use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

class TagsDto extends BaseDto
{
    #[ToIterable(ToIterable::ARRAY)]
    public array $tags = [];
}
```

The item type may be another `BaseDto` class, a backed enum, a compatible interface instance, or a class that can be instantiated from one value. Custom value objects need an explicit reversible representation for JSON persistence; a constructor accepting a scalar does not automatically make a serialized object reversible.

## Backed Enums

String-backed and int-backed enums can be hydrated from their exact backing values or existing cases. Nullable properties and enum items in `ToIterable` are supported.

```php
use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\BaseDto;

enum Status: string
{
    case Active = 'active';
    case Disabled = 'disabled';
}

class UserStatusDto extends BaseDto
{
    public ?Status $status = null;

    #[ToIterable(ToIterable::ARRAY, Status::class)]
    public array $history = [];
}

$dto = UserStatusDto::make(
    status: 'active',
    history: ['disabled', Status::Active],
);
```

Typed properties and `toArray()` retain enum cases; JSON encodes their backing values. Invalid backing values throw `ValueError`; incompatible backing types throw `TypeError`. No implicit UnitEnum or DateTime conversion is performed.

Compatible typed interfaces and abstract DTOs accept existing concrete instances rather than flattening them. For iterable interface or abstract DTO items, native arrays and traversable containers retain compatible items. An abstract DTO or interface cannot be hydrated from a plain array without a concrete type. Concrete nested DTOs, concrete collections previously reconstructed from Arrayable inputs, and `collect()` retain their existing copy semantics. Other compatible objects are retained where appropriate. A standard Laravel Collection passed as the whole payload preserves those instances only for interface or abstract DTO declarations; other fields retain the previous normalization and copy semantics. Custom Arrayable wrappers and collection subclasses still use their own toArray() contract. If that representation flattens the original instances, pass an associative array containing the instances instead.

## Key Mapping

Input keys can be camelCase or snake_case. Output keys are camelCase by default.
Use `MapName` when the external key must be explicit.

```php
use Pepperfm\Ssd\Attributes\MapName;
use Pepperfm\Ssd\BaseDto;

class UserDto extends BaseDto
{
    #[MapName('external_name')]
    public string $displayName;
}
```

```php
$dto = UserDto::make([
    'external_name' => 'Ada',
]);

$dto->displayName; // Ada
$dto->external_name; // Ada
$dto->toArray(); // ['external_name' => 'Ada']
```

## Collections and Helpers

Convert many payloads into DTO instances with `collect()`.

```php
$items = ResponseDataDto::collect($response['data']);
```

Use `only()` and `except()` on serialized DTO output.

```php
$dto->only('data', 'meta');
$dto->except('links');
```

## Eloquent casts

Every DTO extending `BaseDto` can be used as an Eloquent cast for a JSON or JSONB column.

```php
protected function casts(): array
{
    return [
        'profile' => ProfileDto::class,
        'entries' => EntryDto::asCollection(),
    ];
}
```

The collection cast can also be declared as `EntryDto::class . ':collection'`.
A single DTO cast accepts an associative array or a matching DTO instance.
A collection cast accepts an array of DTO payloads or DTO instances, or a Laravel collection of matching DTO instances.

```php
$model->profile = ['display_name' => 'Ada'];
$model->entries = EntryDto::collect([['value' => 'first']]);
$model->save();

$model->profile->displayName = 'Grace';
$model->entries->first()->value = 'updated';
$model->save();
```

Eloquent caches DTO objects and collections, allowing in-place mutations to be persisted.
When assigning a collection, use `EntryDto::collect($payload)` rather than `collect($payload)` so its items are already DTO instances.
Plain arrays of payloads can be assigned directly. Collection keys are preserved. In-place item mutations also preserve the original JSON object shape for numeric-key collections.
SQL NULL remains null; an empty collection remains empty.
Invalid JSON or incompatible payload shapes throw exceptions.
DTO mapping and model serialization still expose only declared public, non-static DTO properties.
Unknown stored JSON fields are preserved when an attribute is read or saved unchanged, including aliases, omitted defaults and empty object/array shapes.

Mutating the cached DTO or collection preserves unknown fields when the mapping is unambiguous. For nested DTOs inside arrays, Laravel collections, ArrayObject and ArrayIterator, the cast tracks object identity rather than guessing by array index. Arbitrary custom iterable containers are not covered by this identity guarantee; use explicit replacement for those containers.
Reassigning the same cached instance is treated as a mutation, not as a full replacement.
Assign a new DTO, a new collection of DTOs, an array, or null to replace the entire value intentionally.
Previously assigned manually constructed DTOs can be reused after another explicit assignment or after reading the current attribute again.
Eloquent does not notify casts when unset(), discardChanges() or setRawAttributes() clears its object cache. Reassigning an old instance immediately after such a reset can therefore be rejected, even if it was manually constructed. Use a new DTO or array for an explicit replacement, or read the current attribute first before reusing a manually constructed DTO. Reusing a previously assigned or hydrated instance on another model is rejected when there is no matching snapshot, even if the destination is null or missing. Use a new DTO or an array for an explicit replacement.

Ambiguous changes (for example, duplicate aliases, removing or reordering items carrying unknown data, or JSON numbers that cannot be re-encoded without changing their numeric value) fail before writing with an exception.
A shallow clone of a model shares its cached DTO objects and is not an independent editing context. A clone with an unavailable matching snapshot is rejected rather than guessed. Use fresh() or replicate() for independent hydration.
Laravel may merge the old object cache during setRawAttributes(..., true). If the raw value changed, the cast rejects the stale merge; to reset raw attributes, clear the cache before syncing with setRawAttributes($attributes)->syncOriginal(), or use refresh().
The cast does not implement optimistic locking or protect against concurrent updates from other processes.

Casts run through Eloquent model attributes; raw query-builder updates and JSON-path updates do not perform DTO hydration.
For collection casts, annotate model properties as `Collection<array-key, EntryDto>|null` where static analysis requires it.

## Serialization

Native arrays and arrays returned by Arrayable values are normalized recursively. Standard Laravel collections preserve keys. ArrayObject, ArrayIterator and non-Arrayable value objects retain their object representation in public `toArray()`; JSON encoding follows their own representation. Arbitrary iterable containers are not automatically reversible or covered by in-place identity tracking. For cyclic DTO graphs or arrays nested 512 levels deep, serialization fails rather than recursing indefinitely. One-shot iterable inputs are consumed during hydration, not treated as repeatable storage containers.


```php
$dto->toArray();
$dto->jsonSerialize();
json_encode($dto);
```

## Testing

```bash
composer test
composer lint
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information about what has changed recently.

## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Security

If you discover any security related issues, please email Damon3453@yandex.ru instead of using the issue tracker.

## Credits

- [Dmitry Gaponenko](https://pepperfm.com)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.

## Laravel Package Boilerplate

This package was generated using the [Laravel Package Boilerplate](https://laravelpackageboilerplate.com).
