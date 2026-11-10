<?php

namespace Toshkq93\BehaviorDiff\Diff;

use Toshkq93\BehaviorDiff\Cases\RequestCase;
use Toshkq93\BehaviorDiff\Result\CaseResult;

/**
 * The outcome of comparing one case between the two versions.
 */
final class Comparison
{
    /** @var RequestCase */
    public $case;

    /** @var CaseResult|null */
    public $old;

    /** @var CaseResult|null */
    public $new;

    /** @var list<Difference> */
    public $differences;

    /** @var bool The old version answered differently on two runs: the case is not deterministic */
    public $unstable;

    /**
     * @param list<Difference> $differences
     */
    public function __construct(RequestCase $case, ?CaseResult $old, ?CaseResult $new, array $differences, bool $unstable = false)
    {
        $this->case = $case;
        $this->old = $old;
        $this->new = $new;
        $this->differences = $differences;
        $this->unstable = $unstable;

        usort($this->differences, function (Difference $a, Difference $b) {
            return $b->severity <=> $a->severity;
        });
    }

    public function severity(): int
    {
        return $this->differences === [] ? 0 : $this->differences[0]->severity;
    }
}
