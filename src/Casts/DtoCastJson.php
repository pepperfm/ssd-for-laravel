<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Casts;

/**
 * @internal
 */
final class DtoCastJson
{
    private const string TOKEN_PATTERN = '~"(?:[^"\\\]|\\\.)*"|[{}\[\],:]|true|false|null|-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?~s';

    public static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function decode(string $value): mixed
    {
        return json_decode($value, flags: JSON_THROW_ON_ERROR);
    }

    public static function equivalent(string $first, string $second): bool
    {
        if ($first === $second) {
            return true;
        }

        try {
            $a = self::decode($first);
            $b = self::decode($second);

            return self::isLossless($first, $a)
                && self::isLossless($second, $b)
                && self::same($a, $b);
        } catch (\JsonException|\UnexpectedValueException) {
            return false;
        }
    }

    public static function isLossless(string $raw, mixed $decoded): bool
    {
        // A re-encode must not erase duplicate object keys or change numeric tokens.
        return self::tokens($raw) === self::tokens(self::encode($decoded));
    }

    public static function same(mixed $first, mixed $second): bool
    {
        return self::canonical($first) === self::canonical($second);
    }

    private static function tokens(string $json): array
    {
        if (preg_match_all(self::TOKEN_PATTERN, $json, $matches) === false) {
            throw new \UnexpectedValueException('Unable to verify JSON token fidelity.');
        }

        return array_map(
            self::normalizeToken(...),
            $matches[0],
        );
    }

    private static function normalizeToken(string $token): array|string
    {
        if ($token[0] === '"') {
            return ['string', self::decode($token)];
        }
        if ($token[0] !== '-' && !ctype_digit($token[0])) {
            return $token;
        }

        // Compare decimal values exactly, without converting the original token to float.
        preg_match('/^(-?)([0-9]+)(?:\.([0-9]+))?(?:[eE]([+-]?[0-9]+))?$/D', $token, $parts);
        $fraction = $parts[3] ?? '';
        $digits = ltrim($parts[2] . $fraction, '0');
        if ($digits === '') {
            return ['number', '0'];
        }

        $exponent = $parts[4] ?? '0';
        if (strlen(ltrim($exponent, '+-0')) > 6) {
            throw new \UnexpectedValueException('JSON number exponent exceeds fidelity verification bounds.');
        }

        $significant = rtrim($digits, '0');
        $scale = (int) $exponent - strlen($fraction) + strlen($digits) - strlen($significant);

        return ['number', $parts[1] . $significant, $scale];
    }

    private static function canonical(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $properties = get_object_vars($value);
            ksort($properties, SORT_STRING);

            return ['object', array_map(self::canonical(...), $properties)];
        }
        if (is_array($value)) {
            return ['array', array_map(self::canonical(...), $value)];
        }

        return $value;
    }
}
