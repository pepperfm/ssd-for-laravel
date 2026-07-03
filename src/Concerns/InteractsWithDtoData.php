<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Concerns;

use Illuminate\Contracts\Support\Arrayable;
use Pepperfm\Ssd\Attributes\MapName;
use Pepperfm\Ssd\Attributes\ToIterable;

trait InteractsWithDtoData
{
    private const string REGEX_NUMERIC = '/(\D)(\d++)/';

    /**
     * @var array<class-string, array{
     *     properties: array<string, array{
     *         reflection: \ReflectionProperty,
     *         mapName: ?string,
     *         toIterable: ?ToIterable,
     *         typeName: ?class-string,
     *         allowsNull: bool
     *     }>,
     *     lookup: array<string, string>
     * }>
     */
    private static array $metadataCache = [];

    /**
     * @return array{
     *     properties: array<string, array{
     *          reflection: \ReflectionProperty,
     *          mapName: ?string,
     *          toIterable: ?ToIterable,
     *          typeName: ?class-string,
     *          allowsNull: bool
     *    }>,
     *    lookup: array<string, string>
     * }
     */
    private static function metadata(): array
    {
        $class = static::class;

        if (isset(self::$metadataCache[$class])) {
            return self::$metadataCache[$class];
        }

        $reflection = new \ReflectionClass($class);
        $properties = [];
        $lookup = [];

        foreach ($reflection->getProperties() as $property) {
            $name = $property->getName();

            $mapAttribute = $property->getAttributes(MapName::class);
            $mapName = $mapAttribute ? $mapAttribute[0]->newInstance()->name : null;

            $toIterable = self::metadataIterableAttribute($class, $property);
            $type = self::metadataType($class, $property);

            $properties[$name] = [
                'reflection' => $property,
                'mapName' => $mapName,
                'toIterable' => $toIterable,
                'typeName' => $type['typeName'],
                'allowsNull' => $type['allowsNull'],
            ];

            $aliases = [
                $name,
                str($name)->camel()->value(),
                str($name)->snake()->value(),
            ];

            if ($mapName !== null) {
                $aliases[] = $mapName;
                $aliases[] = str($mapName)->camel()->value();
                $aliases[] = str($mapName)->snake()->value();
            }

            foreach (array_unique($aliases) as $alias) {
                $normalizedAlias = strtolower($alias);

                if (isset($lookup[$normalizedAlias]) && $lookup[$normalizedAlias] !== $name) {
                    throw new \LogicException(sprintf(
                        'Alias "%s" is ambiguous in %s: properties $%s and $%s resolve to the same key.',
                        $alias,
                        $class,
                        $lookup[$normalizedAlias],
                        $name,
                    ));
                }

                $lookup[$normalizedAlias] = $name;
            }
        }

        return self::$metadataCache[$class] = [
            'properties' => $properties,
            'lookup' => $lookup,
        ];
    }

    /**
     * @param string $class
     * @param \ReflectionProperty $property
     *
     * @return array{typeName: ?class-string, allowsNull: bool}
     */
    private static function metadataType(string $class, \ReflectionProperty $property): array
    {
        $type = $property->getType();
        if ($type === null) {
            return [
                'typeName' => null,
                'allowsNull' => true,
            ];
        }
        if ($type instanceof \ReflectionNamedType) {
            return [
                'typeName' => !$type->isBuiltin() ? $type->getName() : null,
                'allowsNull' => $type->allowsNull(),
            ];
        }
        if ($type instanceof \ReflectionIntersectionType) {
            throw new \LogicException(sprintf(
                'Property %s::$%s uses an unsupported intersection type.',
                $class,
                $property->getName(),
            ));
        }

        $classTypes = [];
        $hasBuiltinAlternative = false;

        foreach ($type->getTypes() as $unionType) {
            if (!$unionType instanceof \ReflectionNamedType || $unionType->getName() === 'null') {
                continue;
            }
            if ($unionType->isBuiltin()) {
                $hasBuiltinAlternative = true;

                continue;
            }

            $classTypes[] = $unionType->getName();
        }

        if (($classTypes !== [] && $hasBuiltinAlternative) || count($classTypes) > 1) {
            throw new \LogicException(sprintf(
                'Property %s::$%s uses an unsupported union type. Use a single DTO class type, a nullable DTO class type, or builtin-only union types.',
                $class,
                $property->getName(),
            ));
        }

        return [
            'typeName' => $classTypes[0] ?? null,
            'allowsNull' => $type->allowsNull(),
        ];
    }

    private static function metadataIterableAttribute(string $class, \ReflectionProperty $property): ?ToIterable
    {
        $attributes = $property->getAttributes(ToIterable::class);
        if (!$attributes) {
            return null;
        }

        $attribute = $attributes[0]->newInstance();

        if (!class_exists($attribute->type) && !interface_exists($attribute->type)) {
            throw new \LogicException(sprintf(
                'Property %s::$%s has invalid ToIterable item type "%s".',
                $class,
                $property->getName(),
                $attribute->type,
            ));
        }
        if ($attribute->castType !== null && !class_exists($attribute->castType)) {
            throw new \LogicException(sprintf(
                'Property %s::$%s has invalid ToIterable cast type "%s".',
                $class,
                $property->getName(),
                $attribute->castType,
            ));
        }

        return $attribute;
    }

    /**
     * @param array<int, mixed> $params
     *
     * @return array<int|string, mixed>
     */
    private function normalizeParams(array $params): array
    {
        if (array_key_exists(0, $params) && count($params) === 1) {
            $value = $params[0];

            if ($value instanceof Arrayable) {
                return $value->toArray();
            }
            if ($value instanceof \Traversable) {
                return iterator_to_array($value);
            }
            if (is_array($value)) {
                return $value;
            }

            return (array) $value;
        }

        return $params;
    }

    private static function resolvePropertyName(int|string $key, array $lookup): ?string
    {
        $candidates = [strtolower((string) $key)];

        if (!is_int($key)) {
            $candidates[] = strtolower(str((string) $key)->camel()->value());
            $candidates[] = strtolower(str((string) $key)->snake()->value());
        }

        foreach (array_unique($candidates) as $candidate) {
            if (isset($lookup[$candidate])) {
                return $lookup[$candidate];
            }
        }

        return null;
    }

    private function serializedPropertyName(string $name, ?string $mapName): string
    {
        if ($mapName !== null) {
            return $mapName;
        }

        return str($name)
            ->camel()
            ->replaceMatches(self::REGEX_NUMERIC, '\1_\2')
            ->value();
    }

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

            if ($toIterable->castType) {
                $this->$propertyName = new $toIterable->castType($converted);

                return;
            }
            if ($typeName && class_exists($typeName) && is_a($typeName, \ArrayAccess::class, true)) {
                $this->$propertyName = new $typeName($converted);

                return;
            }

            $this->$propertyName = $converted;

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
        $class = $attribute->type;

        if ($value instanceof $class) {
            return $value;
        }
        if (is_a($class, self::class, true)) {
            return $class::make($value);
        }

        return $value;
    }

    private function toIterableArray(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }
        if ($value instanceof Arrayable) {
            return $value->toArray();
        }
        if ($value instanceof \Traversable) {
            return iterator_to_array($value);
        }

        return null;
    }

    private function normalizeOutputArray(array $value): array
    {
        foreach ($value as $key => $item) {
            if ($item instanceof self) {
                $value[$key] = $item->toArray();

                continue;
            }
            if ($item instanceof Arrayable) {
                $value[$key] = $item->toArray();

                continue;
            }
            if (is_array($item)) {
                $value[$key] = $this->normalizeOutputArray($item);
            }
        }

        return $value;
    }
}
