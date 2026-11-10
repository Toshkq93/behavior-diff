<?php

namespace Toshkq93\BehaviorDiff\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Toshkq93\BehaviorDiff\Cases\RequestCase;
use Toshkq93\BehaviorDiff\Diff\Differ;
use Toshkq93\BehaviorDiff\Diff\Difference;
use Toshkq93\BehaviorDiff\Diff\JsonDiff;
use Toshkq93\BehaviorDiff\Diff\Normalizer;
use Toshkq93\BehaviorDiff\Diff\TextDiff;
use Toshkq93\BehaviorDiff\Result\CaseResult;

class DifferTest extends TestCase
{
    private function compare(CaseResult $old, CaseResult $new, ?CaseResult $noise = null, ?Normalizer $normalizer = null): array
    {
        $case = new RequestCase($old->id, 'GET', '/x');

        return (new Differ($normalizer))->compareCase($case, $old, $new, $noise)->differences;
    }

    public function test_identical_results_have_no_differences(): void
    {
        $this->assertSame([], $this->compare(new CaseResult('a', 200, [], 'ok'), new CaseResult('a', 200, [], 'ok')));
    }

    public function test_crash_in_new_version_is_critical(): void
    {
        $differences = $this->compare(
            new CaseResult('a', 200, [], 'ok'),
            new CaseResult('a', 500, [], '', [['type' => 'fatal', 'message' => 'Uncaught TypeError: x', 'file' => 'a.php', 'line' => 3]])
        );

        $this->assertSame(Difference::CRITICAL, $differences[0]->severity);
        $this->assertSame(['status', 'error', 'body'], array_map(function ($d) {
            return $d->kind;
        }, $differences));
    }

    public function test_a_different_failure_is_not_a_new_crash(): void
    {
        $differences = $this->compare(
            new CaseResult('a', 500, [], '', [['type' => 'exception', 'message' => 'ErrorException: A non well formed numeric value encountered']]),
            new CaseResult('a', 500, [], '', [['type' => 'exception', 'message' => 'TypeError: Unsupported operand types: string * float']])
        );

        $this->assertSame(Difference::HIGH, $differences[0]->severity);
        $this->assertStringStartsWith('Different exception: TypeError', $differences[0]->title);
    }

    public function test_php_versions_of_the_runs_are_masked(): void
    {
        $normalizer = (new Normalizer())->forRuns([['php' => '7.4.33'], ['php' => '8.1.34']]);

        $this->assertSame('Laravel v8.83.29 (PHP v{php})', $normalizer->text('Laravel v8.83.29 (PHP v7.4.33)'));
        $this->assertSame('Laravel v8.83.29 (PHP v{php})', $normalizer->text('Laravel v8.83.29 (PHP v8.1.34)'));
        $this->assertSame('version 18.1.345', $normalizer->text('version 18.1.345'));
    }

    public function test_json_values_keep_their_types(): void
    {
        $differences = $this->compare(
            new CaseResult('a', 200, [], '{"total":"1200","items":[1,2]}'),
            new CaseResult('a', 200, [], '{"total":"1200.00","items":[1,2]}')
        );

        $this->assertCount(1, $differences);
        $this->assertSame('$.total: "1200" → "1200.00"', $differences[0]->details);
    }

    public function test_noise_run_hides_volatile_fields_and_lines(): void
    {
        $json = $this->compare(
            new CaseResult('a', 200, [], '{"id":1,"token":"aaa"}'),
            new CaseResult('a', 200, [], '{"id":2,"token":"bbb"}'),
            new CaseResult('a', 200, [], '{"id":1,"token":"ccc"}')
        );

        $this->assertCount(1, $json);
        $this->assertSame('$.id: 1 → 2', $json[0]->details);

        $text = $this->compare(
            new CaseResult('a', 200, [], "title\nrandom 1\nfooter"),
            new CaseResult('a', 200, [], "title\nrandom 2\nfooter"),
            new CaseResult('a', 200, [], "title\nrandom 3\nfooter")
        );

        $this->assertSame([], $text);
    }

    public function test_only_new_errors_are_reported(): void
    {
        $deprecation = ['type' => 'deprecated', 'message' => 'Creation of dynamic property A::$b is deprecated', 'file' => 'a.php', 'line' => 1];
        $warning = ['type' => 'warning', 'message' => 'Undefined variable $x', 'file' => 'a.php', 'line' => 9];

        $differences = $this->compare(
            new CaseResult('a', 200, [], 'ok', [$warning]),
            new CaseResult('a', 200, [], 'ok', [$warning, $deprecation])
        );

        $this->assertCount(1, $differences);
        $this->assertSame(Difference::LOW, $differences[0]->severity);
    }

    public function test_effects_are_compared(): void
    {
        $differences = $this->compare(
            new CaseResult('a', 200, [], 'ok', [], ['mail' => ["To: a@b.c\nSubject: Hi"]]),
            new CaseResult('a', 200, [], 'ok', [], [])
        );

        $this->assertSame(Difference::HIGH, $differences[0]->severity);
        $this->assertSame('Mail: 1 → 0', $differences[0]->title);
    }

    public function test_normalizer_masks_tokens_paths_and_now(): void
    {
        $normalizer = (new Normalizer([], ['/srv/app-new']))->withClock([strtotime('2026-11-04 09:00:00')]);

        $this->assertSame(
            '<input type="hidden" name="_token" value="*"> at {now} in index.php, created 2001-01-01 10:00:00',
            $normalizer->text('<input type="hidden" name="_token" value="abc123"> at 2026-11-04 09:05:43 in /srv/app-new/index.php, created 2001-01-01 10:00:00')
        );

        $this->assertSame(
            $normalizer->errorSignature(['type' => 'warning', 'message' => 'Oops in /srv/app-new/a.php on line 12']),
            $normalizer->errorSignature(['type' => 'warning', 'message' => 'Oops in a.php on line 40'])
        );
    }

    public function test_text_diff_finds_changed_lines(): void
    {
        $hunks = TextDiff::hunks("a\nb\nc\nd", "a\nB\nc\nd\ne");

        $this->assertSame([
            ['old_start' => 1, 'old' => ['b'], 'new' => ['B']],
            ['old_start' => 4, 'old' => [], 'new' => ['e']],
        ], $hunks);
    }

    public function test_json_diff_reports_missing_keys(): void
    {
        $this->assertSame(
            ['$.a' => [1, JsonDiff::MISSING], '$.list[1]' => [JsonDiff::MISSING, 3]],
            JsonDiff::diff(['a' => 1, 'list' => [2]], ['list' => [2, 3]])
        );
    }
}
