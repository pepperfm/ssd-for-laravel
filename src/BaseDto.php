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
        $metadata = self::metadata();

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
        $metadata = self::metadata();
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
        $metadata = self::metadata();
        $propertyName = self::resolvePropertyName($name, $metadata['lookup']);

        if ($propertyName === null || !isset($metadata['properties'][$propertyName])) {
            throw new \OutOfBoundsException("Property $name does not exist in " . static::class);
        }

        $this->assignValue($propertyName, $value, $metadata['properties'][$propertyName]);
    }

    public function __isset(string $name): bool
    {
        $metadata = self::metadata();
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
        // @phpstan-ignore new.static (make forwards arguments to the consumer DTO constructor.)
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
        /** @var array<int, true> $serializing */
        static $serializing = [];

        $objectId = spl_object_id($this);
        if (isset($serializing[$objectId])) {
            throw new \UnexpectedValueException('Recursive DTO serialization is not supported.');
        }

        $serializing[$objectId] = true;

        try {
            $metadata = self::metadata();
            $result = [];

            foreach ($metadata['properties'] as $name => $info) {
                if (!$info['reflection']->isInitialized($this)) {
                    continue;
                }

                $result[$info['serializedName']] = $this->normalizeOutputValue($this->$name);
            }

            return $result;
        } finally {
            unset($serializing[$objectId]);
        }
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
