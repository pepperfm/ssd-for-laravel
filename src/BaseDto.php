<?php

declare(strict_types=1);

namespace Pepperfm\Ssd;

use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Pepperfm\Ssd\Concerns\InteractsWithDtoData;
use Pepperfm\Ssd\Casts\DtoCast;

abstract class BaseDto implements \JsonSerializable, Arrayable, Castable
{
    use InteractsWithDtoData;

    public function __construct(mixed ...$params)
    {
        $payload = $this->normalizeParams($params);
        $metadata = static::metadata();

        foreach ($payload as $key => $value) {
            $resolved = self::resolvePropertyName($key, $metadata['lookup']);

            if ($resolved === null || !isset($metadata['properties'][$resolved])) {
                continue;
            }

            $this->assignValue($resolved, $value, $metadata['properties'][$resolved]);
        }
    }

    public function __get(string $name): mixed
    {
        $metadata = static::metadata();
        $propertyName = self::resolvePropertyName($name, $metadata['lookup']);

        if ($propertyName === null || !isset($metadata['properties'][$propertyName])) {
            throw new \OutOfBoundsException("Property $name does not exist in " . static::class);
        }

        $reflection = $metadata['properties'][$propertyName]['reflection'];
        if (!$reflection->isInitialized($this)) {
            return null;
        }

        return $this->$propertyName;
    }

    public function __set(string $name, mixed $value): void
    {
        $metadata = static::metadata();
        $propertyName = self::resolvePropertyName($name, $metadata['lookup']);

        if ($propertyName === null || !isset($metadata['properties'][$propertyName])) {
            throw new \OutOfBoundsException("Property $name does not exist in " . static::class);
        }

        $this->assignValue($propertyName, $value, $metadata['properties'][$propertyName]);
    }

    public function __isset(string $name): bool
    {
        $metadata = static::metadata();
        $propertyName = self::resolvePropertyName($name, $metadata['lookup']);

        if ($propertyName === null || !isset($metadata['properties'][$propertyName])) {
            return false;
        }

        $reflection = $metadata['properties'][$propertyName]['reflection'];

        return $reflection->isInitialized($this) && $this->$propertyName !== null;
    }

    public static function castUsing(array $arguments): DtoCast
    {
        if ($arguments !== [] && $arguments !== ['collection']) {
            throw new \InvalidArgumentException('Unsupported SSD cast arguments. Use the collection option or no arguments.');
        }

        return new DtoCast(static::class, $arguments === ['collection']);
    }

    public static function asCollection(): string
    {
        return static::class . ':collection';
    }

    public static function make(...$params): static
    {
        return new static(...$params);
    }

    /**
     * @template TKey of array-key
     *
     * @param Arrayable|iterable<TKey, mixed> $params
     *
     * @return Collection<TKey, static>
     */
    public static function collect(Arrayable|iterable $params): Collection
    {
        if ($params instanceof Arrayable) {
            $params = $params->toArray();
        }
        if ($params instanceof \Traversable) {
            $params = iterator_to_array($params);
        }

        $collection = collect();
        foreach ($params as $key => $item) {
            $collection->put($key, static::make($item));
        }

        return $collection;
    }

    public function toArray(): array
    {
        $metadata = static::metadata();
        $result = [];

        foreach ($metadata['properties'] as $name => $info) {
            $reflection = $info['reflection'];

            if (!$reflection->isInitialized($this)) {
                continue;
            }

            $value = $this->$name;
            if ($value instanceof self) {
                $value = $value->toArray();
            } elseif ($value instanceof Arrayable) {
                $value = $value->toArray();
            } elseif (is_array($value)) {
                $value = $this->normalizeOutputArray($value);
            }

            $result[$this->serializedPropertyName($name, $info['mapName'])] = $value;
        }

        return $result;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    final public function except(...$keys): array
    {
        return Arr::except($this->toArray(), count($keys) === 1 ? $keys[0] : $keys);
    }

    final public function only(...$keys): array
    {
        return Arr::only($this->toArray(), count($keys) === 1 ? $keys[0] : $keys);
    }
}
