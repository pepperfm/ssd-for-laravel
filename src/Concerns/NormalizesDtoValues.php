<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Concerns;

use Illuminate\Contracts\Support\Arrayable;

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
