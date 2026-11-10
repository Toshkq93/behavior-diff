<?php

namespace Toshkq93\BehaviorDiff\Diff;

/**
 * Line diff of two texts.
 *
 * Common leading and trailing lines are cut first; the middle is compared
 * with an LCS table when small enough, otherwise reported as one change.
 */
final class TextDiff
{
    const MAX_TABLE = 250000; // cells of the LCS table (500 x 500 lines)

    /**
     * @return list<array{old_start: int, old: list<string>, new: list<string>}> hunks; old_start is a 0-based line index in $old
     */
    public static function hunks(string $old, string $new): array
    {
        if ($old === $new) {
            return [];
        }

        $a = explode("\n", $old);
        $b = explode("\n", $new);

        $start = 0;
        $max = min(count($a), count($b));

        while ($start < $max && $a[$start] === $b[$start]) {
            $start++;
        }

        $endA = count($a) - 1;
        $endB = count($b) - 1;

        while ($endA >= $start && $endB >= $start && $a[$endA] === $b[$endB]) {
            $endA--;
            $endB--;
        }

        $midA = array_slice($a, $start, $endA - $start + 1);
        $midB = array_slice($b, $start, $endB - $start + 1);

        if (count($midA) * count($midB) > self::MAX_TABLE) {
            return [['old_start' => $start, 'old' => $midA, 'new' => $midB]];
        }

        return self::lcsHunks($midA, $midB, $start);
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     * @return list<array{old_start: int, old: list<string>, new: list<string>}>
     */
    private static function lcsHunks(array $a, array $b, int $offset): array
    {
        $n = count($a);
        $m = count($b);
        $table = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $table[$i][$j] = $a[$i] === $b[$j]
                    ? $table[$i + 1][$j + 1] + 1
                    : max($table[$i + 1][$j], $table[$i][$j + 1]);
            }
        }

        $hunks = [];
        $current = null;
        $i = 0;
        $j = 0;

        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
                if ($current !== null) {
                    $hunks[] = $current;
                    $current = null;
                }

                $i++;
                $j++;
                continue;
            }

            if ($current === null) {
                $current = ['old_start' => $offset + $i, 'old' => [], 'new' => []];
            }

            if ($j < $m && ($i >= $n || $table[$i][$j + 1] >= $table[$i + 1][$j])) {
                $current['new'][] = $b[$j++];
            } else {
                $current['old'][] = $a[$i++];
            }
        }

        if ($current !== null) {
            $hunks[] = $current;
        }

        return $hunks;
    }

    /**
     * Old line indexes touched by the hunks (an insertion touches the line it is inserted before).
     *
     * @param list<array{old_start: int, old: list<string>, new: list<string>}> $hunks
     * @return array<int, true>
     */
    public static function touchedLines(array $hunks): array
    {
        $lines = [];

        foreach ($hunks as $hunk) {
            $count = max(1, count($hunk['old']));

            for ($k = 0; $k < $count; $k++) {
                $lines[$hunk['old_start'] + $k] = true;
            }
        }

        return $lines;
    }

    /**
     * @param list<array{old_start: int, old: list<string>, new: list<string>}> $hunks
     */
    public static function render(array $hunks, int $maxHunks = 5, int $maxLineLength = 300): string
    {
        $out = [];
        $cut = function ($line) use ($maxLineLength) {
            return strlen($line) > $maxLineLength ? substr($line, 0, $maxLineLength).'…' : $line;
        };

        foreach (array_slice($hunks, 0, $maxHunks) as $hunk) {
            $out[] = '@@ line '.($hunk['old_start'] + 1).' @@';

            foreach (array_slice($hunk['old'], 0, 10) as $line) {
                $out[] = '- '.$cut($line);
            }

            if (count($hunk['old']) > 10) {
                $out[] = '- … '.(count($hunk['old']) - 10).' more lines';
            }

            foreach (array_slice($hunk['new'], 0, 10) as $line) {
                $out[] = '+ '.$cut($line);
            }

            if (count($hunk['new']) > 10) {
                $out[] = '+ … '.(count($hunk['new']) - 10).' more lines';
            }
        }

        if (count($hunks) > $maxHunks) {
            $out[] = '… '.(count($hunks) - $maxHunks).' more changes';
        }

        return implode("\n", $out);
    }
}
