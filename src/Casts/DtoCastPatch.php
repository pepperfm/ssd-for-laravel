<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Casts;

use Pepperfm\Ssd\BaseDto;
use Pepperfm\Ssd\Attributes\MapName;
use Pepperfm\Ssd\Concerns\ResolvesDtoPropertyNames;
use Illuminate\Support\Collection;

/**
 * @internal
 */
final class DtoCastPatch
{
    use ResolvesDtoPropertyNames;

    /** @var array<class-string<BaseDto>, array{array<string, string>, array<string, string>}> */
    private static array $propertyMaps = [];

    public static function merge(DtoCastSnapshot $snapshot, string $normalized, BaseDto|Collection $value): string
    {
        $raw = $snapshot->raw;
        $before = $snapshot->normalized;
        $unchanged = DtoCastJson::equivalent($before, $normalized);

        if (DtoCastJson::equivalent($raw, $before)) {
            return $unchanged ? $raw : $normalized;
        }

        $original = DtoCastJson::decode($raw);
        $old = DtoCastJson::decode($before);
        $new = DtoCastJson::decode($normalized);

        if ($unchanged || !DtoCastJson::isLossless($raw, $original)) {
            self::ambiguous();
        }

        $patched = self::patch($original, $old, $new, $value, $snapshot, []);

        return DtoCastJson::encode($patched);
    }

    private static function patch(
        mixed $raw,
        mixed $old,
        mixed $new,
        mixed $value,
        DtoCastSnapshot $snapshot,
        array $path,
    ): mixed {
        if (DtoCastJson::same($raw, $old)) {
            return $new;
        }
        if ($value instanceof BaseDto && $snapshot->hasSameObject($path, $value)) {
            return self::patchObject($raw, $old, $new, $value, $snapshot, $path);
        }
        if ($value instanceof Collection || $value instanceof \ArrayObject || $value instanceof \ArrayIterator || is_array($value)) {
            return self::patchItems($raw, $old, $new, $value, $snapshot, $path);
        }

        self::ambiguous();
    }

    private static function patchItems(
        mixed $raw,
        mixed $old,
        mixed $new,
        array|\ArrayIterator|\ArrayObject|Collection $value,
        DtoCastSnapshot $snapshot,
        array $path,
    ): mixed {
        if (
            (!is_array($raw) && !$raw instanceof \stdClass)
            || (!is_array($old) && !$old instanceof \stdClass)
            || get_debug_type($old) !== get_debug_type($new)
        ) {
            self::ambiguous();
        }

        $rawItems = (array) $raw;
        $oldItems = (array) $old;
        $newItems = (array) $new;
        $items = match (true) {
            $value instanceof Collection => $value->all(),
            $value instanceof \ArrayObject || $value instanceof \ArrayIterator => $value->getArrayCopy(),
            default => $value,
        };

        if (
            array_keys($rawItems) !== array_keys($oldItems)
            || array_keys($oldItems) !== array_keys($newItems)
            || array_keys($newItems) !== array_keys($items)
        ) {
            self::ambiguous();
        }

        foreach ($items as $key => $item) {
            $itemPath = [...$path, $key];
            // Even equal projections do not prove identity when unknown fields are present.
            if (!$item instanceof BaseDto || !$snapshot->hasSameObject($itemPath, $item)) {
                self::ambiguous();
            }

            if (!DtoCastJson::same($oldItems[$key], $newItems[$key])) {
                $rawItems[$key] = self::patch($rawItems[$key], $oldItems[$key], $newItems[$key], $item, $snapshot, $itemPath);
            } elseif (!DtoCastJson::same($rawItems[$key], $oldItems[$key]) && !$snapshot->hasSameObjectsAt($itemPath, $item)) {
                self::ambiguous();
            }
        }

        return $raw instanceof \stdClass ? (object) $rawItems : $rawItems;
    }

    private static function patchObject(
        mixed $raw,
        mixed $old,
        mixed $new,
        BaseDto $dto,
        DtoCastSnapshot $snapshot,
        array $path,
    ): \stdClass {
        if (!$raw instanceof \stdClass || !$old instanceof \stdClass || !$new instanceof \stdClass) {
            self::ambiguous();
        }

        [$properties, $lookup] = self::propertyMap($dto);
        $rawKeys = [];

        foreach (array_keys(get_object_vars($raw)) as $key) {
            $property = self::resolvePropertyName($key, $lookup);
            if ($property !== null) {
                $rawKeys[$property][] = $key;
            }
        }

        $oldFields = get_object_vars($old);
        $newFields = get_object_vars($new);
        $values = get_object_vars($dto);

        foreach (array_unique([...array_keys($oldFields), ...array_keys($newFields)]) as $key) {
            $had = array_key_exists($key, $oldFields);
            $has = array_key_exists($key, $newFields);

            $property = $properties[$key] ?? null;
            $keys = $property === null ? [] : ($rawKeys[$property] ?? []);

            if ($had && $has && DtoCastJson::same($oldFields[$key], $newFields[$key])) {
                if ($property !== null) {
                    foreach ($keys as $rawKey) {
                        if (
                            !DtoCastJson::same($raw->{$rawKey}, $oldFields[$key])
                            && !$snapshot->hasSameObjectsAt([...$path, $property], $values[$property] ?? null)
                        ) {
                            self::ambiguous();
                        }
                    }
                }

                continue;
            }

            if ($property === null || count($keys) > 1) {
                self::ambiguous();
            }

            $rawKey = $keys[0] ?? $key;
            if ($keys === []) {
                // A custom serialized key must not overwrite an unmapped stored field.
                if (property_exists($raw, (string) $rawKey)) {
                    self::ambiguous();
                }
                if ($has) {
                    $raw->{$rawKey} = $newFields[$key];
                }

                continue;
            }

            if (!$had) {
                self::ambiguous();
            }
            if (!$has) {
                if (!DtoCastJson::same($raw->{$rawKey}, $oldFields[$key])) {
                    self::ambiguous();
                }

                unset($raw->{$rawKey});

                continue;
            }

            $raw->{$rawKey} = self::patch(
                $raw->{$rawKey},
                $oldFields[$key],
                $newFields[$key],
                $values[$property] ?? null,
                $snapshot,
                [...$path, $property],
            );
        }

        return $raw;
    }

    private static function propertyMap(BaseDto $dto): array
    {
        $class = $dto::class;
        if (isset(self::$propertyMaps[$class])) {
            return self::$propertyMaps[$class];
        }

        $properties = [];
        $lookup = [];
        $reflection = new \ReflectionClass($class);

        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $name = $property->getName();
            $mapName = ($property->getAttributes(MapName::class)[0] ?? null)?->newInstance()->name;
            $serialized = self::serializedPropertyName($name, $mapName);

            if (isset($properties[$serialized])) {
                self::ambiguous();
            }

            $properties[$serialized] = $name;

            foreach (self::propertyAliases($name, $mapName) as $alias) {
                $lookup[strtolower($alias)] = $name;
            }
        }

        return self::$propertyMaps[$class] = [$properties, $lookup];
    }

    private static function ambiguous(): never
    {
        throw new \UnexpectedValueException('Cannot safely merge the DTO mutation into stored JSON. Assign a new DTO or array to replace it explicitly.');
    }
}
