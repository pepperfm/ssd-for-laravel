<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Concerns;

use Illuminate\Contracts\Support\Arrayable;
use Pepperfm\Ssd\Attributes\ToIterable;

trait CastsDtoAttributes
{
    /**
     * @param array{
     *     reflection: \ReflectionProperty,
     *     mapName: ?string,
     *     toIterable: ?ToIterable,
     *     typeName: ?string,
     *     allowsNull: bool
     * } $meta
     * @param string $propertyName
     * @param mixed $value
     */
    private function assignValue(string $propertyName, mixed $value, array $meta): void
    {
        if (!property_exists($this, $propertyName)) {
            return;
        }
        if ($value === null) {
            if ($meta['allowsNull']) {
                $this->$propertyName = null;
            }

            return;
        }
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        $toIterable = $meta['toIterable'];
        $typeName = $meta['typeName'];

        if ($toIterable && ($items = $this->toIterableArray($value)) !== null) {
            $converted = array_map(fn($item) => $this->convertIterableItem($item, $toIterable), $items);

            $this->$propertyName = $this->convertIterableCollection($converted, $toIterable);

            return;
        }

        if ($typeName && class_exists($typeName)) {
            if (is_a($typeName, self::class, true)) {
                $this->$propertyName = $value instanceof $typeName ? $value : $typeName::make($value);

                return;
            }
            if ($value instanceof $typeName) {
                $this->$propertyName = $value;

                return;
            }
            if (
                is_a($typeName, \ArrayAccess::class, true) &&
                ($items = $this->toIterableArray($value)) !== null
            ) {
                $this->$propertyName = new $typeName($items);

                return;
            }
        }

        $this->$propertyName = $value;
    }

    private function convertIterableItem(mixed $value, ToIterable $attribute): mixed
    {
        $class = $attribute->itemType;

        if ($class === null) {
            return $value;
        }

        if ($value instanceof $class) {
            return $value;
        }
        if (is_a($class, self::class, true)) {
            return $class::make($value);
        }

        if (interface_exists($class)) {
            throw new \UnexpectedValueException(sprintf('Iterable item must be an instance of "%s".', $class));
        }
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }
        if ($value instanceof \Traversable) {
            $value = iterator_to_array($value);
        }

        return new $class($value);
    }

    private function convertIterableCollection(array $items, ToIterable $attribute): mixed
    {
        if ($attribute->collectionType === ToIterable::ARRAY) {
            return $items;
        }

        $collectionType = $attribute->collectionType;

        return new $collectionType($items);
    }
}
