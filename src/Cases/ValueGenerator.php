<?php

namespace Toshkq93\BehaviorDiff\Cases;

use Toshkq93\BehaviorDiff\Discovery\Param;

/**
 * Values to send for a parameter: one valid value for the base request and
 * edge values that exercise the behaviour PHP versions disagree on:
 * loose comparisons ("abc" == 0), numeric strings, empty values, arrays
 * passed to string functions, out-of-range numbers.
 */
final class ValueGenerator
{
    /** Marks a variant in which the parameter is not sent at all. */
    const MISSING = "\0missing";

    /**
     * @return mixed
     */
    public function valid(Param $param)
    {
        if ($param->values !== []) {
            return $param->values[0];
        }

        switch ($param->type) {
            case Param::TYPE_INT:
                return '1';
            case Param::TYPE_FLOAT:
                return '1.5';
            case Param::TYPE_BOOL:
                return '1';
            case Param::TYPE_EMAIL:
                return 'test@example.com';
            case Param::TYPE_DATE:
                return '2024-01-15';
            case Param::TYPE_ARRAY:
                return ['test'];
            default:
                return $param->maxLength !== null && $param->maxLength < 4 ? str_repeat('a', $param->maxLength) : 'test';
        }
    }

    /**
     * Variants of a parameter: label => value (or self::MISSING).
     *
     * @return array<string, mixed>
     */
    public function variants(Param $param): array
    {
        $variants = [];

        // Other known values (existing ids, enum cases) come first: they are real data.
        foreach (array_slice($param->values, 1) as $value) {
            $variants[self::describe($value)] = $value;
        }

        if ($param->in === Param::IN_PATH) {
            $variants['999999999'] = '999999999';
            $variants['abc'] = 'abc';
            $variants['0'] = '0';

            return $variants;
        }

        $variants['missing'] = self::MISSING;
        $variants['""'] = '';

        switch ($param->type) {
            case Param::TYPE_INT:
                $edges = ['0', '-1', 'abc', '1abc', '1.5', ' 1', '99999999999999999999'];
                break;
            case Param::TYPE_FLOAT:
                $edges = ['0', 'abc', '1,5', '1e3', '-0'];
                break;
            case Param::TYPE_BOOL:
                $edges = ['0', 'true', 'false', 'abc'];
                break;
            case Param::TYPE_EMAIL:
                $edges = ['not-an-email', '0'];
                break;
            case Param::TYPE_DATE:
                $edges = ['2024-02-30', 'abc', '0000-00-00', '0'];
                break;
            case Param::TYPE_ARRAY:
                $edges = ['abc'];
                break;
            default:
                $edges = ['0', 'abc', '1e3', ' ', '<b>x</b>', str_repeat('a', $param->maxLength !== null ? $param->maxLength + 1 : 300)];
        }

        foreach ($edges as $value) {
            $variants[self::describe($value)] = $value;
        }

        if ($param->type !== Param::TYPE_ARRAY) {
            // An array where a string is expected: TypeError in strlen(), trim(), ... on PHP 8.
            $variants['[array]'] = ['x'];
        }

        return $variants;
    }

    /**
     * @param mixed $value
     */
    public static function describe($value): string
    {
        if ($value === self::MISSING) {
            return 'missing';
        }

        if (is_array($value)) {
            return '[array]';
        }

        $value = (string) $value;

        if ($value === '') {
            return '""';
        }

        return strlen($value) > 20 ? substr($value, 0, 8).'…('.strlen($value).' chars)' : $value;
    }
}
