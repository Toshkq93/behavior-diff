<?php

namespace Toshkq93\BehaviorDiff\Diff;

/**
 * Structural diff of two decoded JSON documents.
 * Keeps types: "1" and 1, "1200" and "1200.00" are different values.
 */
final class JsonDiff
{
    const MISSING = '(missing)';

    /**
     * @param mixed $old
     * @param mixed $new
     * @return array<string, array{0: mixed, 1: mixed}> path => [old, new]
     */
    public static function diff($old, $new, string $path = '$'): array
    {
        if (is_array($old) && is_array($new)) {
            $changes = [];
            $keys = array_unique(array_merge(array_keys($old), array_keys($new)));

            foreach ($keys as $key) {
                $child = $path.(is_int($key) ? '['.$key.']' : '.'.$key);

                if (! array_key_exists($key, $new)) {
                    $changes[$child] = [$old[$key], self::MISSING];
                } elseif (! array_key_exists($key, $old)) {
                    $changes[$child] = [self::MISSING, $new[$key]];
                } else {
                    $changes += self::diff($old[$key], $new[$key], $child);
                }
            }

            return $changes;
        }

        return $old === $new ? [] : [$path => [$old, $new]];
    }

    /**
     * @param array<string, array{0: mixed, 1: mixed}> $changes
     */
    public static function render(array $changes, int $max = 15): string
    {
        $out = [];

        foreach (array_slice($changes, 0, $max, true) as $path => $values) {
            $out[] = $path.': '.self::export($values[0]).' → '.self::export($values[1]);
        }

        if (count($changes) > $max) {
            $out[] = '… '.(count($changes) - $max).' more changes';
        }

        return implode("\n", $out);
    }

    /**
     * @param mixed $value
     */
    private static function export($value): string
    {
        if ($value === self::MISSING) {
            return self::MISSING;
        }

        $json = (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

        return strlen($json) > 120 ? substr($json, 0, 120).'…' : $json;
    }
}
