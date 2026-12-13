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
    /** @param class-string<BaseDto> $dtoClass */
    public function __construct(
        private readonly string $dtoClass,
        private readonly bool $collection = false,
    ) {
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): BaseDto|Collection|null
    {
        if ($value === null) {
            return null;
        }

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

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return json_encode($this->normalize($value, forStorage: true), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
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

        try {
            return $this->canonicalJson(json_decode($firstValue, flags: JSON_THROW_ON_ERROR))
                === $this->canonicalJson(json_decode($secondValue, flags: JSON_THROW_ON_ERROR));
        } catch (\JsonException) {
            // Allow replacing invalid stored JSON without treating it as equivalent.
            return false;
        }
    }

    private function canonicalJson(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $properties = get_object_vars($value);
            ksort($properties);

            return ['object', array_map($this->canonicalJson(...), $properties)];
        }
        if (is_array($value)) {
            return ['array', array_map($this->canonicalJson(...), $value)];
        }

        return $value;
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
