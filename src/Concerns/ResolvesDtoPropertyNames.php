<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Concerns;

trait ResolvesDtoPropertyNames
{
    private const string REGEX_NUMERIC = '/(\D)(\d++)/';

    private static function propertyAliases(string $name, ?string $mapName): array
    {
        $aliases = [$name, str($name)->camel()->value(), str($name)->snake()->value()];

        if ($mapName !== null) {
            $aliases[] = $mapName;
            $aliases[] = str($mapName)->camel()->value();
            $aliases[] = str($mapName)->snake()->value();
        }

        return array_unique($aliases);
    }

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

    private static function serializedPropertyName(string $name, ?string $mapName): string
    {
        return $mapName ?? str($name)
            ->camel()
            ->replaceMatches(self::REGEX_NUMERIC, '\1_\2')
            ->value();
    }
}
