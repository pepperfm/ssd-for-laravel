<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Pepperfm\Ssd\BaseDto;

/**
 * @implements CastsAttributes<BaseDto|Collection<array-key, BaseDto>, array|BaseDto|Collection<array-key, BaseDto>>
 */
final class DtoCast implements CastsAttributes, SerializesCastableAttributes
{
    /**
     * @var \WeakMap<BaseDto|Collection, DtoCastState>|null
     */
    private static ?\WeakMap $states = null;

    /** @var \WeakMap<Model, array<string, \WeakReference|null>>|null */
    private static ?\WeakMap $active = null;

    /**
     * @param class-string<BaseDto> $dtoClass
     */
    public function __construct(
        private readonly string $dtoClass,
        private readonly bool $collection = false,
    ) {
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): BaseDto|Collection|null
    {
        if ($value === null) {
            $this->rememberActive($model, $key, null);

            return null;
        }

        $dto = $this->hydrateJson($value);
        if ($dto !== null) {
            $this->remember($model, $key, $dto, $value, $this->encode($dto), hydrated: true);
        } else {
            $this->rememberActive($model, $key, null);
        }

        return $dto;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            $this->rememberActive($model, $key, null);

            return null;
        }

        $raw = $attributes[$key] ?? null;
        $state = is_object($value) ? (self::$states[$value] ?? null) : null;
        $snapshot = $state?->find($model, $key, $raw);

        if ($state !== null && ($snapshot === null || $snapshot->raw !== $raw)) {
            $active = self::$active[$model] ?? [];

            // Eloquent does not notify casts when it clears its object cache.
            // A subsequent getter or assignment can establish a different active value.
            // Otherwise a stale cache merge is indistinguishable from explicit reuse.
            if (
                $snapshot !== null
                && !$state->hydrated
                && array_key_exists($key, $active)
                && $active[$key]?->get() !== $value
            ) {
                $snapshot = null;
            } else {
                throw new \UnexpectedValueException('Cannot safely reuse a DTO after its stored JSON changed. Assign a new DTO or array explicitly.');
            }
        }

        $normalized = $this->encode($value);
        $result = $normalized;

        if ($snapshot !== null) {
            if (DtoCastJson::equivalent($snapshot->normalized, $normalized) && $snapshot->hasSameObjects($value)) {
                $state->remember($model, $snapshot);
                $this->rememberActive($model, $key, $value);

                return $snapshot->raw;
            }

            $result = DtoCastPatch::merge($snapshot, $normalized, $value);

            if (
                $result !== $normalized
                && !DtoCastJson::equivalent($snapshot->normalized, $normalized)
                && !DtoCastJson::equivalent($this->encode($this->hydrateJson($result)), $normalized)
            ) {
                throw new \UnexpectedValueException('The DTO mutation cannot be restored unambiguously from stored JSON.');
            }
        }
        if ($value instanceof BaseDto || $value instanceof Collection) {
            $this->remember($model, $key, $value, $result, $normalized);
        } else {
            $this->rememberActive($model, $key, null);
        }

        return $result;
    }

    private function hydrateJson(string $value): BaseDto|Collection|null
    {
        $payload = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        if ($payload === null) {
            return null;
        }

        if (!$this->collection) {
            return $this->hydrate($payload);
        }
        if (!is_array($payload)) {
            throw new \InvalidArgumentException('A DTO collection requires an array of DTO payloads.');
        }

        foreach ($payload as $item) {
            $this->assertPayload($item);
        }

        return $this->dtoClass::collect($payload);
    }

    private function remember(
        Model $model,
        string $key,
        BaseDto|Collection $value,
        string $raw,
        string $normalized,
        bool $hydrated = false,
    ): void {
        self::$states ??= new \WeakMap();
        $state = self::$states[$value] ??= new DtoCastState($hydrated);
        $state->remember($model, new DtoCastSnapshot($key, $raw, $normalized, $value));
        $this->rememberActive($model, $key, $value);
    }

    private function rememberActive(Model $model, string $key, BaseDto|Collection|null $value): void
    {
        self::$active ??= new \WeakMap();
        $attributes = self::$active[$model] ?? [];
        $attributes[$key] = $value === null ? null : \WeakReference::create($value);
        self::$active[$model] = $attributes;
    }

    private function encode(mixed $value): string
    {
        return DtoCastJson::encode($this->normalize($value, forStorage: true));
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        return $value === null ? null : $this->normalize($value);
    }

    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        if ($firstValue === null || $secondValue === null) {
            return $firstValue === $secondValue;
        }

        return DtoCastJson::equivalent($firstValue, $secondValue);
    }

    private function normalize(mixed $value, bool $forStorage = false): array|\stdClass
    {
        if (!$this->collection) {
            $payload = $this->hydrate($value)->toArray();

            return $forStorage ? (object) $payload : $payload;
        }
        if (!is_array($value) && !$value instanceof Collection) {
            throw new \InvalidArgumentException('A DTO collection requires an array or a collection of DTO instances.');
        }

        $payload = [];
        foreach ($value as $key => $item) {
            // Eloquent caches assigned objects as-is, so collections must already contain DTOs.
            if ($value instanceof Collection && !$item instanceof $this->dtoClass) {
                throw new \InvalidArgumentException('Use the DTO collect() method before assigning a collection.');
            }

            $data = $this->hydrate($item)->toArray();
            $payload[$key] = $forStorage ? (object) $data : $data;
        }

        return $payload;
    }

    private function hydrate(mixed $value): BaseDto
    {
        if ($value instanceof $this->dtoClass) {
            return $value;
        }

        $this->assertPayload($value);

        return $this->dtoClass::make($value);
    }

    private function assertPayload(mixed $value): void
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new \InvalidArgumentException(sprintf('Expected a %s instance or an associative DTO payload.', $this->dtoClass));
        }
    }
}
