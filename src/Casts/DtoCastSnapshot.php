<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Casts;

use Pepperfm\Ssd\BaseDto;
use Illuminate\Support\Collection;

/**
 * @internal
 */
final class DtoCastSnapshot
{
    /**
     * @var array<string, \WeakReference<object>>
     */
    private array $objects;

    public function __construct(
        public readonly string $key,
        public readonly string $raw,
        public readonly string $normalized,
        BaseDto|Collection $value,
    ) {
        $this->objects = self::objects($value);
    }

    public function hasSameObjects(BaseDto|Collection $value): bool
    {
        return $this->hasSameObjectsAt([], $value);
    }

    public function hasSameObjectsAt(array $path, mixed $value): bool
    {
        $current = [];
        self::capture($value, $path, $current, []);
        $key = DtoCastJson::encode($path);
        $prefix = $path === [] ? '[' : substr($key, 0, -1) . ',';
        $original = array_filter(
            $this->objects,
            static fn(string $candidate) => $candidate === $key || str_starts_with($candidate, $prefix),
            ARRAY_FILTER_USE_KEY,
        );

        if (array_keys($original) !== array_keys($current)) {
            return false;
        }

        return array_all($current, fn($reference, $objectPath) => $original[$objectPath]->get() === $reference->get());
    }

    public function hasSameObject(array $path, BaseDto $value): bool
    {
        return ($this->objects[DtoCastJson::encode($path)] ?? null)?->get() === $value;
    }

    private static function objects(BaseDto|Collection $value): array
    {
        $objects = [];
        self::capture($value, [], $objects, []);

        return $objects;
    }

    private static function capture(mixed $value, array $path, array &$objects, array $ancestors): void
    {
        if (count($path) >= 512) {
            return;
        }
        if (is_object($value)) {
            $id = spl_object_id($value);
            if (isset($ancestors[$id])) {
                return;
            }

            $ancestors[$id] = true;
            $objects[DtoCastJson::encode($path)] = \WeakReference::create($value);
        }
        if ($value instanceof BaseDto) {
            $value = get_object_vars($value);
        } elseif ($value instanceof Collection) {
            $value = $value->all();
        } elseif ($value instanceof \ArrayObject || $value instanceof \ArrayIterator) {
            $value = $value->getArrayCopy();
        }
        if (!is_array($value)) {
            return;
        }

        foreach ($value as $key => $item) {
            self::capture($item, [...$path, $key], $objects, $ancestors);
        }
    }
}
