<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Casts;

use Illuminate\Database\Eloquent\Model;

/**
 * @internal
 */
final class DtoCastState
{
    /**
     * @var \WeakMap<Model, array<string, DtoCastSnapshot>>
     */
    private \WeakMap $models;

    private ?DtoCastSnapshot $first = null;

    private ?DtoCastSnapshot $latest = null;

    public function __construct(
        public readonly bool $hydrated,
    ) {
        $this->models = new \WeakMap();
    }

    public function find(Model $model, string $key, ?string $raw): ?DtoCastSnapshot
    {
        $own = $this->models[$model][$key] ?? null;
        if ($own !== null) {
            return $own;
        }

        // A shallow Eloquent clone inherits the same cached object, not the model identity.
        foreach ($this->models as $attributes) {
            $candidate = $attributes[$key] ?? null;
            if ($candidate !== null && $candidate->raw === $raw) {
                return $candidate;
            }
        }

        return array_find(
            [$this->first, $this->latest],
            fn($candidate) => $candidate !== null && $candidate->key === $key && $candidate->raw === $raw
        );
    }

    public function remember(Model $model, DtoCastSnapshot $snapshot): void
    {
        $attributes = $this->models[$model] ?? [];
        $attributes[$snapshot->key] = $snapshot;
        $this->models[$model] = $attributes;
        $this->first ??= $snapshot;
        $this->latest = $snapshot;
    }
}
