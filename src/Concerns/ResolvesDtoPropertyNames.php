<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Concerns;

trait ResolvesDtoPropertyNames
{
    private const string REGEX_NUMERIC = '/(\D)(\d++)/';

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
}
