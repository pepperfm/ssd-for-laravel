<?php

declare(strict_types=1);

namespace Pepperfm\Ssd;

use Pepperfm\Ssd\Attributes\MapName;
use Pepperfm\Ssd\Attributes\ToIterable;
use Pepperfm\Ssd\Concerns\ResolvesDtoPropertyNames;

/**
 * @internal
 */
final class DtoMetadata
{
    use ResolvesDtoPropertyNames;

    /**
     * @var array<class-string, array{
     *     properties: array<string, array{
     *         reflection: \ReflectionProperty,
     *         mapName: ?string,
     *         serializedName: string,
     *         toIterable: ?ToIterable,
     *         typeName: ?class-string,
     *         allowsNull: bool,
     *         abstractDto: bool
     *     }>,
     *     lookup: array<string, string>,
     *     serializedLookup: array<array-key, string>,
     *     ambiguousSerialization: bool
     * }>
     */
    private static array $metadataCache = [];

    /**
     * @return array{
     *     properties: array<string, array{
     *          reflection: \ReflectionProperty,
     *          mapName: ?string,
     *          serializedName: string,
     *          toIterable: ?ToIterable,
     *          typeName: ?class-string,
     *          allowsNull: bool,
     *          abstractDto: bool
     *    }>,
     *    lookup: array<string, string>,
     *    serializedLookup: array<array-key, string>,
     *    ambiguousSerialization: bool
     * }
     */
    public static function for(string $class): array
    {

        if (isset(self::$metadataCache[$class])) {
            return self::$metadataCache[$class];
        }

        $reflection = new \ReflectionClass($class);
        $properties = [];
        $lookup = [];
        $serializedLookup = [];
        $ambiguousSerialization = false;

        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $name = $property->getName();

            $mapAttribute = $property->getAttributes(MapName::class);
            $mapName = $mapAttribute ? $mapAttribute[0]->newInstance()->name : null;

            $type = self::metadataType($class, $property);
            $toIterable = self::metadataIterableAttribute($class, $property);

            $serializedName = self::serializedPropertyName($name, $mapName);
            if (isset($serializedLookup[$serializedName])) {
                $ambiguousSerialization = true;
            }
            $serializedLookup[$serializedName] = $name;

            $properties[$name] = [
                'reflection' => $property,
                'mapName' => $mapName,
                'serializedName' => $serializedName,
                'toIterable' => $toIterable,
                'typeName' => $type['typeName'],
                'allowsNull' => $type['allowsNull'],
                'abstractDto' => $type['typeName'] !== null
                    && is_a($type['typeName'], BaseDto::class, true)
                    && new \ReflectionClass($type['typeName'])->isAbstract(),
            ];

            foreach (self::propertyAliases($name, $mapName) as $alias) {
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
            'serializedLookup' => $serializedLookup,
            'ambiguousSerialization' => $ambiguousSerialization,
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
                'typeName' => !$type->isBuiltin() ? self::resolveMetadataTypeName($type, $property) : null,
                'allowsNull' => $type->allowsNull(),
            ];
        }
        if (!$type instanceof \ReflectionUnionType) {
            throw new \LogicException(sprintf(
                'Property %s::$%s uses an unsupported intersection type.',
                $class,
                $property->getName(),
            ));
        }

        $classTypes = [];
        $hasBuiltinAlternative = false;

        foreach ($type->getTypes() as $unionType) {
            if (!$unionType instanceof \ReflectionNamedType) {
                throw new \LogicException(sprintf(
                    'Property %s::$%s uses an unsupported intersection type inside a union.',
                    $class,
                    $property->getName(),
                ));
            }
            if ($unionType->getName() === 'null') {
                continue;
            }
            if ($unionType->isBuiltin()) {
                $hasBuiltinAlternative = true;

                continue;
            }

            $classTypes[] = self::resolveMetadataTypeName($unionType, $property);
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

    private static function resolveMetadataTypeName(\ReflectionNamedType $type, \ReflectionProperty $property): string
    {
        return match ($type->getName()) {
            'self' => $property->getDeclaringClass()->getName(),
            'parent' => $property->getDeclaringClass()->getParentClass()->getName(),
            default => $type->getName(),
        };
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
            || !self::acceptsArray($constructor->getParameters()[0]->getType())
        ) {
            throw new \LogicException(sprintf(
                'Property %s::$%s has unsupported ToIterable collection type "%s". The collection class must be instantiable from an array.',
                $class,
                $property->getName(),
                $collectionType,
            ));
        }
    }

    private static function acceptsArray(?\ReflectionType $type): bool
    {
        if ($type === null) {
            return true;
        }
        if ($type instanceof \ReflectionUnionType) {
            return array_any($type->getTypes(), self::acceptsArray(...));
        }

        return $type instanceof \ReflectionNamedType && in_array($type->getName(), ['array', 'iterable', 'mixed'], true);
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
        if (is_a($itemType, BaseDto::class, true) || is_a($itemType, \BackedEnum::class, true)) {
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
        if ($type === null) {
            return;
        }

        $types = $type instanceof \ReflectionUnionType ? $type->getTypes() : [$type];
        $collectionType = $attribute->collectionType;

        foreach ($types as $candidate) {
            if (!$candidate instanceof \ReflectionNamedType) {
                continue;
            }

            $propertyType = self::resolveMetadataTypeName($candidate, $property);
            $compatible = match ($propertyType) {
                'mixed' => true,
                'array' => $collectionType === ToIterable::ARRAY,
                'iterable' => $collectionType === ToIterable::ARRAY || is_a($collectionType, \Traversable::class, true),
                'object' => $collectionType !== ToIterable::ARRAY,
                default => !$candidate->isBuiltin()
                    && $collectionType !== ToIterable::ARRAY
                    && is_a($collectionType, $propertyType, true),
            };

            if ($compatible) {
                return;
            }
        }

        throw new \LogicException(sprintf(
            'Property %s::$%s is typed as "%s" but ToIterable collection type "%s" is configured.',
            $class,
            $property->getName(),
            (string) $type,
            $collectionType,
        ));
    }
}
