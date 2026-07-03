<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Concerns;

use Pepperfm\Ssd\Attributes\MapName;
use Pepperfm\Ssd\Attributes\ToIterable;

trait BuildsDtoMetadata
{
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

            $type = self::metadataType($class, $property);
            $toIterable = self::metadataIterableAttribute($class, $property);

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
        /** @var \Pepperfm\Ssd\Attributes\ToIterable $attribute */
        $attribute = $attributes[0]->newInstance();

        self::assertIterableCollectionType($class, $property, $attribute);
        self::assertIterableItemType($class, $property, $attribute);
        self::assertIterablePropertyType($class, $property, $attribute);

        return $attribute;
    }

    private static function assertIterableCollectionType(
        string $class,
        \ReflectionProperty $property,
        ToIterable $attribute,
    ): void {
        $collectionType = $attribute->collectionType;

        if ($collectionType === ToIterable::ARRAY) {
            return;
        }
        if (!class_exists($collectionType)) {
            throw new \LogicException(sprintf(
                'Property %s::$%s has invalid ToIterable collection type "%s".',
                $class,
                $property->getName(),
                $collectionType,
            ));
        }
        if (!is_a($collectionType, \ArrayAccess::class, true) && !is_a($collectionType, \Traversable::class, true)) {
            throw new \LogicException(sprintf(
                'Property %s::$%s has unsupported ToIterable collection type "%s". Use "%s" or a collection class that implements ArrayAccess or Traversable.',
                $class,
                $property->getName(),
                $collectionType,
                ToIterable::ARRAY,
            ));
        }

        $reflection = new \ReflectionClass($collectionType);
        $constructor = $reflection->getConstructor();

        if (
            $constructor === null
            || !$reflection->isInstantiable()
            || $constructor->getNumberOfParameters() === 0
            || $constructor->getNumberOfRequiredParameters() > 1
        ) {
            throw new \LogicException(sprintf(
                'Property %s::$%s has unsupported ToIterable collection type "%s". The collection class must be instantiable from an array.',
                $class,
                $property->getName(),
                $collectionType,
            ));
        }
    }

    private static function assertIterableItemType(
        string $class,
        \ReflectionProperty $property,
        ToIterable $attribute,
    ): void {
        $itemType = $attribute->itemType;

        if ($itemType === null || interface_exists($itemType)) {
            return;
        }
        if (!class_exists($itemType)) {
            throw new \LogicException(sprintf(
                'Property %s::$%s has invalid ToIterable item type "%s".',
                $class,
                $property->getName(),
                $itemType,
            ));
        }
        if (is_a($itemType, self::class, true)) {
            return;
        }

        $reflection = new \ReflectionClass($itemType);
        $constructor = $reflection->getConstructor();

        if (
            $constructor === null
            || !$reflection->isInstantiable()
            || $constructor->getNumberOfParameters() === 0
            || $constructor->getNumberOfRequiredParameters() > 1
        ) {
            throw new \LogicException(sprintf(
                'Property %s::$%s has unsupported ToIterable item type "%s". The item class must be a DTO or be instantiable from one value.',
                $class,
                $property->getName(),
                $itemType,
            ));
        }
    }

    private static function assertIterablePropertyType(
        string $class,
        \ReflectionProperty $property,
        ToIterable $attribute,
    ): void {
        $type = $property->getType();

        if (!$type instanceof \ReflectionNamedType) {
            return;
        }

        $propertyType = $type->getName();
        if ($propertyType === ToIterable::ARRAY) {
            if ($attribute->collectionType !== ToIterable::ARRAY) {
                throw new \LogicException(sprintf(
                    'Property %s::$%s is typed as array but ToIterable collection type "%s" is configured.',
                    $class,
                    $property->getName(),
                    $attribute->collectionType,
                ));
            }

            return;
        }
        if ($type->isBuiltin()) {
            return;
        }
        if ($attribute->collectionType === ToIterable::ARRAY || !is_a($attribute->collectionType, $propertyType, true)) {
            throw new \LogicException(sprintf(
                'Property %s::$%s is typed as "%s" but ToIterable collection type "%s" is configured.',
                $class,
                $property->getName(),
                $propertyType,
                $attribute->collectionType,
            ));
        }
    }
}
