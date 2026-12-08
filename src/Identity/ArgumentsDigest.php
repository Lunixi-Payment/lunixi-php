<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * `ArgumentsDigest::of($value)`: `"sha256:" + lowercase hex` of SHA-256 over
 * the UTF-8 bytes of the canonical JSON of `$value`. Send it as
 * `argumentsDigest` to `agents->verify()` (with `reserve: true`) and again to
 * `agents->commitReservation()`: the reservation is bound to the exact tool
 * arguments. Same result as the Node SDK `argumentsDigest()`.
 *
 * Canonical JSON is RFC 8785 restricted to integers: object members sorted by
 * key in UTF-16 code-unit order, no whitespace, strings escaped as in RFC 8785
 * (only `"`, `\` and control characters below U+0020; everything else as raw
 * UTF-8), `true` / `false` / `null`, and integers with a magnitude of at most
 * 9007199254740991 written in plain decimal.
 *
 * A number is encoded by its value, not its PHP type: a float holding a whole
 * number within that range is that integer (`1.0` → `1`, `-0.0` → `0`), as
 * RFC 8785 produces and as the other Lunixi SDKs do.
 *
 * PHP arrays: a list (keys 0, 1, 2 … in order) is a JSON array, any other
 * array is a JSON object (integer keys become strings). An empty array `[]` is
 * the empty JSON array; write the empty JSON object as `new \stdClass()` (or
 * `(object) []`). A `\stdClass` is always an object. To hash arguments that
 * arrived as JSON, decode them with `json_decode($json)` (objects kept), not
 * `json_decode($json, true)`, so `{}` and `[]` stay apart.
 *
 * A fraction, a number beyond that range, NaN / INF, a string that is not
 * valid UTF-8, a resource and any other object throw
 * {@see ConfigurationException}: pass amounts and decimals as strings
 * (`"12.50"`, `"12500"`).
 */
final class ArgumentsDigest
{
    private const MAX_SAFE = 9007199254740991;
    private const ADVICE = 'pass amounts and decimals as strings.';

    private function __construct()
    {
    }

    /**
     * `"sha256:<64 lowercase hex>"` of the canonical JSON of `$value`.
     *
     * @param mixed $value
     * @throws ConfigurationException
     */
    public static function of($value): string
    {
        return 'sha256:' . hash('sha256', self::canonicalJson($value));
    }

    /**
     * The canonical JSON text {@see of()} hashes.
     *
     * @param mixed $value
     * @throws ConfigurationException
     */
    public static function canonicalJson($value): string
    {
        return self::encode($value, 0);
    }

    /** @param mixed $value */
    private static function encode($value, int $depth): string
    {
        if ($depth > 512) {
            throw self::refuse('a structure nested this deep');
        }
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            if ($value > self::MAX_SAFE || $value < -self::MAX_SAFE) {
                throw self::refuse('an integer beyond 9007199254740991');
            }

            return (string) $value;
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw self::refuse('NaN or an infinite number');
            }
            if (floor($value) !== $value) {
                throw self::refuse('a non-integer number');
            }
            if (abs($value) > self::MAX_SAFE) {
                throw self::refuse('an integer beyond 9007199254740991');
            }

            return (string) (int) $value;
        }
        if (is_string($value)) {
            return self::string($value);
        }
        if ($value instanceof \stdClass) {
            return self::object(get_object_vars($value), $depth);
        }
        if (is_array($value)) {
            if ($value === [] || self::isList($value)) {
                $entries = [];
                foreach ($value as $entry) {
                    $entries[] = self::encode($entry, $depth + 1);
                }

                return '[' . implode(',', $entries) . ']';
            }

            return self::object($value, $depth);
        }

        throw self::refuse('a value of type ' . (is_object($value) ? 'object' : gettype($value)));
    }

    /** @param array<int|string,mixed> $members */
    private static function object(array $members, int $depth): string
    {
        $keyed = [];
        foreach ($members as $key => $entry) {
            $name = (string) $key;
            $keyed[] = [self::utf16Key($name), $name, $entry];
        }
        usort($keyed, static function (array $left, array $right): int {
            return strcmp($left[0], $right[0]);
        });
        $parts = [];
        foreach ($keyed as [, $name, $entry]) {
            $parts[] = self::string($name) . ':' . self::encode($entry, $depth + 1);
        }

        return '{' . implode(',', $parts) . '}';
    }

    private static function string(string $value): string
    {
        if (preg_match('//u', $value) !== 1) {
            throw self::refuse('a string that is not valid UTF-8');
        }
        $out = '"';
        $length = strlen($value);
        for ($index = 0; $index < $length; $index++) {
            $char = $value[$index];
            $byte = ord($char);
            if ($char === '"') {
                $out .= '\\"';
            } elseif ($char === '\\') {
                $out .= '\\\\';
            } elseif ($byte < 0x20) {
                $out .= self::control($byte);
            } else {
                $out .= $char;
            }
        }

        return $out . '"';
    }

    private static function control(int $byte): string
    {
        switch ($byte) {
            case 0x08:
                return '\\b';
            case 0x09:
                return '\\t';
            case 0x0a:
                return '\\n';
            case 0x0c:
                return '\\f';
            case 0x0d:
                return '\\r';
            default:
                return sprintf('\\u%04x', $byte);
        }
    }

    /**
     * Big-endian UTF-16 bytes of a valid UTF-8 string: comparing them byte by
     * byte is comparing UTF-16 code units (RFC 8785 member order), which is
     * not the same as comparing UTF-8 bytes or code points.
     */
    private static function utf16Key(string $value): string
    {
        if (preg_match('//u', $value) !== 1) {
            throw self::refuse('a key that is not valid UTF-8');
        }
        $out = '';
        $length = strlen($value);
        $index = 0;
        while ($index < $length) {
            $byte = ord($value[$index]);
            if ($byte < 0x80) {
                $point = $byte;
                $index += 1;
            } elseif ($byte < 0xe0) {
                $point = (($byte & 0x1f) << 6) | (ord($value[$index + 1]) & 0x3f);
                $index += 2;
            } elseif ($byte < 0xf0) {
                $point = (($byte & 0x0f) << 12) | ((ord($value[$index + 1]) & 0x3f) << 6) | (ord($value[$index + 2]) & 0x3f);
                $index += 3;
            } else {
                $point = (($byte & 0x07) << 18) | ((ord($value[$index + 1]) & 0x3f) << 12)
                    | ((ord($value[$index + 2]) & 0x3f) << 6) | (ord($value[$index + 3]) & 0x3f);
                $index += 4;
            }
            if ($point >= 0x10000) {
                $point -= 0x10000;
                $out .= pack('n', 0xd800 | ($point >> 10)) . pack('n', 0xdc00 | ($point & 0x3ff));
            } else {
                $out .= pack('n', $point);
            }
        }

        return $out;
    }

    private static function refuse(string $what): ConfigurationException
    {
        return new ConfigurationException('argumentsDigest cannot encode ' . $what . '; ' . self::ADVICE);
    }

    /** @param array<mixed> $value */
    private static function isList(array $value): bool
    {
        $expected = 0;
        foreach ($value as $key => $_) {
            if ($key !== $expected++) {
                return false;
            }
        }

        return true;
    }
}
