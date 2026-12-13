<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Concerns;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;

trait NormalizesDtoValues
{
    /**
     * @param array<int, mixed> $params
     *
     * @return array<int|string, mixed>
     */
    private function normalizeParams(array $params): array
    {
        if (array_key_exists(0, $params) && count($params) === 1) {
            $value = $params[0];
            if ($value instanceof Collection && $value::class === Collection::class) {
                return $this->normalizeCollectionPayload($value);
            }

            return $this->toIterableArray($value) ?? (array) $value;
        }

        return $params;
    }

    private function normalizeCollectionPayload(Collection $payload): array
    {
        $metadata = self::metadata();
        $result = $payload->all();

        foreach ($result as $key => $value) {
            if (!$value instanceof Arrayable) {
                continue;
            }

            $property = self::resolvePropertyName($key, $metadata['lookup']);
            $meta = $property === null ? null : $metadata['properties'][$property];
            $type = $meta['typeName'] ?? null;
            $attribute = $meta['toIterable'] ?? null;
            $itemType = $attribute?->itemType;

            // Keep instances only where hydration requires a concrete implementation.
            // Other fields retain Collection::toArray() semantics, including copies.
            if (
                ($attribute === null && $type !== null && $value instanceof $type && self::requiresConcreteIterableItem($type))
                || ($itemType !== null && $value instanceof \Traversable && self::requiresConcreteIterableItem($itemType))
            ) {
                continue;
            }

            $result[$key] = $value->toArray();
        }

        return $result;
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

    private function normalizeOutputValue(mixed $value, int $depth = 0): mixed
    {
        if ($value instanceof Collection && $value::class === Collection::class) {
            $value = $value->all();
        } elseif ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        return is_array($value) ? $this->normalizeOutputArray($value, $depth) : $value;
    }

    private function normalizeOutputArray(array $value, int $depth = 0): array
    {
        if ($depth >= 512) {
            throw new \UnexpectedValueException('Recursive or excessively nested DTO array.');
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->normalizeOutputValue($item, $depth + 1);
        }

        return $value;
    }
}
