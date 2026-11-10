<?php

namespace Toshkq93\BehaviorDiff\Report;

use Toshkq93\BehaviorDiff\Diff\Comparison;
use Toshkq93\BehaviorDiff\Diff\Difference;

/**
 * Counts and grouping shared by the console and the HTML report.
 */
final class Summary
{
    /** @var list<Comparison> */
    public $comparisons;

    /** @var int */
    public $total = 0;

    /** @var int */
    public $identical = 0;

    /** @var int */
    public $unstable = 0;

    /** @var array<int, int> severity => number of cases whose worst difference has it */
    public $bySeverity = [Difference::CRITICAL => 0, Difference::HIGH => 0, Difference::MEDIUM => 0, Difference::LOW => 0];

    /** @var int endpoints with at least one case */
    public $endpoints = 0;

    /** @var array<string, list<Comparison>> endpoint => comparisons with differences, worst endpoint first */
    public $groups = [];

    /** @var array<string, string> */
    public $oldMeta;

    /** @var array<string, string> */
    public $newMeta;

    /**
     * @param list<Comparison>     $comparisons
     * @param array<string, mixed> $oldMeta
     * @param array<string, mixed> $newMeta
     */
    public function __construct(array $comparisons, array $oldMeta = [], array $newMeta = [])
    {
        $this->comparisons = $comparisons;
        $this->oldMeta = $oldMeta;
        $this->newMeta = $newMeta;
        $endpoints = [];
        $worst = [];

        foreach ($comparisons as $comparison) {
            $this->total++;
            $endpoints[$comparison->case->endpoint] = true;

            if ($comparison->unstable) {
                $this->unstable++;
            }

            $severity = $comparison->severity();

            if ($severity === 0) {
                $this->identical++;
                continue;
            }

            $this->bySeverity[$severity]++;
            $endpoint = $comparison->case->endpoint;
            $this->groups[$endpoint][] = $comparison;
            $worst[$endpoint] = max(isset($worst[$endpoint]) ? $worst[$endpoint] : 0, $severity);
        }

        $this->endpoints = count($endpoints);

        foreach ($this->groups as $endpoint => $items) {
            usort($items, function (Comparison $a, Comparison $b) {
                return $b->severity() <=> $a->severity();
            });
            $this->groups[$endpoint] = $items;
        }

        $sizes = array_map('count', $this->groups);

        uksort($this->groups, function ($a, $b) use ($worst, $sizes) {
            return [$worst[$b], $sizes[$b]] <=> [$worst[$a], $sizes[$a]];
        });
    }

    public function failed(int $minSeverity = Difference::MEDIUM): bool
    {
        foreach ($this->bySeverity as $severity => $count) {
            if ($severity >= $minSeverity && $count > 0) {
                return true;
            }
        }

        return false;
    }
}
