<?php

namespace Toshkq93\BehaviorDiff\Runner;

use Toshkq93\BehaviorDiff\Cases\RequestCase;
use Toshkq93\BehaviorDiff\Result\CaseResult;
use Toshkq93\BehaviorDiff\Result\ResultFile;

/**
 * Sends cases to one version of the application and records what it did.
 */
interface Runner
{
    /**
     * @param list<RequestCase>                              $cases
     * @param callable(RequestCase, CaseResult): void|null   $progress
     */
    public function run(array $cases, ResultFile $results, ?callable $progress = null): void;
}
