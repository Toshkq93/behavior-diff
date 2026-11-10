<?php

namespace Toshkq93\BehaviorDiff\Diff;

use Toshkq93\BehaviorDiff\Cases\RequestCase;
use Toshkq93\BehaviorDiff\Result\CaseResult;

/**
 * Compares the results of the old and the new version case by case.
 *
 * An optional second run of the old version ("noise") shows what changes
 * between two identical runs (timestamps, random values): JSON fields and
 * text lines that differ there are not reported.
 */
final class Differ
{
    /** Headers that carry behaviour; the others (Date, Server, X-Powered-By, ...) are ignored. */
    const HEADERS = ['location', 'content-type', 'content-disposition', 'cache-control', 'www-authenticate', 'refresh'];

    /** @var Normalizer */
    private $normalizer;

    public function __construct(?Normalizer $normalizer = null)
    {
        $this->normalizer = $normalizer !== null ? $normalizer : new Normalizer();
    }

    /**
     * @param list<RequestCase>              $cases
     * @param array<string, CaseResult>      $old
     * @param array<string, CaseResult>      $new
     * @param array<string, CaseResult>|null $noise second run of the old version
     * @return list<Comparison>
     */
    public function compare(array $cases, array $old, array $new, ?array $noise = null): array
    {
        $comparisons = [];

        foreach ($cases as $case) {
            $a = isset($old[$case->id]) ? $old[$case->id] : null;
            $b = isset($new[$case->id]) ? $new[$case->id] : null;

            if ($a === null && $b === null) {
                continue;
            }

            $comparisons[] = $this->compareCase($case, $a, $b, $noise !== null && isset($noise[$case->id]) ? $noise[$case->id] : null);
        }

        return $comparisons;
    }

    public function compareCase(RequestCase $case, ?CaseResult $old, ?CaseResult $new, ?CaseResult $noise = null): Comparison
    {
        if ($old === null || $new === null) {
            $which = $old === null ? 'old' : 'new';

            return new Comparison($case, $old, $new, [
                new Difference(Difference::MEDIUM, 'missing', "No result from the {$which} version: the case was not run."),
            ]);
        }

        $unstable = $noise !== null && $noise->status !== $old->status;
        $differences = [];

        if ($old->status !== $new->status) {
            $differences[] = $this->statusDifference($old, $new);
        }

        foreach (self::HEADERS as $name) {
            $a = isset($old->headers[$name]) ? $this->normalizer->text($old->headers[$name]) : null;
            $b = isset($new->headers[$name]) ? $this->normalizer->text($new->headers[$name]) : null;
            $c = $noise !== null && isset($noise->headers[$name]) ? $this->normalizer->text($noise->headers[$name]) : null;

            if ($name === 'content-type') {
                $a = $a !== null ? strtolower(str_replace(' ', '', $a)) : null;
                $b = $b !== null ? strtolower(str_replace(' ', '', $b)) : null;
                $c = $c !== null ? strtolower(str_replace(' ', '', $c)) : null;
            }

            if ($a !== $b && ($noise === null || $a === $c)) {
                $differences[] = new Difference(
                    Difference::MEDIUM,
                    'header',
                    "Header {$name} changed",
                    '- '.($a !== null ? $a : '(none)')."\n+ ".($b !== null ? $b : '(none)')
                );
            }
        }

        $body = $this->bodyDifference($old, $new, $noise);

        if ($body !== null) {
            $differences[] = $body;
        }

        foreach ($this->errorDifferences($old, $new) as $difference) {
            $differences[] = $difference;
        }

        foreach ($this->effectDifferences($old, $new, $noise) as $difference) {
            $differences[] = $difference;
        }

        return new Comparison($case, $old, $new, $differences, $unstable);
    }

    private function statusDifference(CaseResult $old, CaseResult $new): Difference
    {
        $crash = ($new->status === 0 || $new->status >= 500) && $old->status > 0 && $old->status < 500;
        $title = 'Status '.self::status($old->status).' → '.self::status($new->status);

        return new Difference($crash ? Difference::CRITICAL : Difference::HIGH, 'status', $title);
    }

    private function bodyDifference(CaseResult $old, CaseResult $new, ?CaseResult $noise): ?Difference
    {
        $a = $this->normalizer->text($old->body);
        $b = $this->normalizer->text($new->body);

        if ($a === $b) {
            return null;
        }

        $c = $noise !== null ? $this->normalizer->text($noise->body) : null;
        $jsonA = self::json($a);
        $jsonB = self::json($b);

        if ($jsonA !== null && $jsonB !== null) {
            $changes = JsonDiff::diff($jsonA[0], $jsonB[0]);

            if ($c !== null && ($jsonC = self::json($c)) !== null) {
                $changes = array_diff_key($changes, JsonDiff::diff($jsonA[0], $jsonC[0]));
            }

            if ($changes === []) {
                return null;
            }

            return new Difference(Difference::MEDIUM, 'body', count($changes).' JSON '.(count($changes) === 1 ? 'value' : 'values').' changed', JsonDiff::render($changes));
        }

        $hunks = TextDiff::hunks($a, $b);

        if ($c !== null) {
            $noisy = TextDiff::touchedLines(TextDiff::hunks($a, $c));
            $hunks = array_values(array_filter($hunks, function (array $hunk) use ($noisy) {
                return array_diff_key(TextDiff::touchedLines([$hunk]), $noisy) !== [];
            }));
        }

        if ($hunks === []) {
            return null;
        }

        return new Difference(Difference::MEDIUM, 'body', 'Response body changed', TextDiff::render($hunks));
    }

    /**
     * Errors the new version raises and the old one did not, and old errors that are gone
     * when they were fatal (the page now works differently).
     *
     * @return list<Difference>
     */
    private function errorDifferences(CaseResult $old, CaseResult $new): array
    {
        $oldErrors = $this->errorCounts($old->errors);
        $differences = [];
        $seen = [];

        foreach ($new->errors as $error) {
            $signature = $this->normalizer->errorSignature($error);

            if (isset($seen[$signature])) {
                continue;
            }

            $seen[$signature] = true;
            $newCount = count(array_filter($new->errors, function ($e) use ($signature) {
                return $this->normalizer->errorSignature($e) === $signature;
            }));
            $oldCount = isset($oldErrors[$signature]) ? $oldErrors[$signature] : 0;

            if ($newCount <= $oldCount) {
                continue;
            }

            $type = isset($error['type']) ? (string) $error['type'] : 'error';
            $where = isset($error['file']) && $error['file'] !== '' ? $error['file'].':'.(isset($error['line']) ? $error['line'] : '?') : '';
            $severity = self::errorSeverity($type);
            $label = 'New';

            // The old version failed here too: a different failure, not a new crash.
            if ($severity === Difference::CRITICAL && self::failed($old)) {
                $severity = Difference::HIGH;
                $label = 'Different';
            }

            $differences[] = new Difference(
                $severity,
                'error',
                $label.' '.$type.': '.self::shorten($this->normalizer->text(isset($error['message']) ? (string) $error['message'] : ''), 160),
                trim($where.($newCount > 1 ? "\n×{$newCount}" : ''))
            );
        }

        return $differences;
    }

    /**
     * @param list<array<string, mixed>> $errors
     * @return array<string, int>
     */
    private function errorCounts(array $errors): array
    {
        $counts = [];

        foreach ($errors as $error) {
            $signature = $this->normalizer->errorSignature($error);
            $counts[$signature] = isset($counts[$signature]) ? $counts[$signature] + 1 : 1;
        }

        return $counts;
    }

    /**
     * @return list<Difference>
     */
    private function effectDifferences(CaseResult $old, CaseResult $new, ?CaseResult $noise): array
    {
        $differences = [];
        $kinds = array_unique(array_merge(array_keys($old->effects), array_keys($new->effects)));
        sort($kinds);

        foreach ($kinds as $kind) {
            $a = $this->effects($old, $kind);
            $b = $this->effects($new, $kind);

            if ($a === $b) {
                continue;
            }

            if ($noise !== null && $this->effects($noise, $kind) !== $a) {
                // The old version itself does not repeat this effect identically.
                $hunks = TextDiff::hunks(implode("\n", $a), implode("\n", $b));
                $noisy = TextDiff::touchedLines(TextDiff::hunks(implode("\n", $a), implode("\n", $this->effects($noise, $kind))));
                $hunks = array_values(array_filter($hunks, function (array $hunk) use ($noisy) {
                    return array_diff_key(TextDiff::touchedLines([$hunk]), $noisy) !== [];
                }));

                if ($hunks === []) {
                    continue;
                }
            }

            $title = count($a) === count($b)
                ? ucfirst($kind).' effects changed'
                : ucfirst($kind).': '.count($a).' → '.count($b);

            $differences[] = new Difference(
                Difference::HIGH,
                'effect',
                $title,
                TextDiff::render(TextDiff::hunks(implode("\n", $a), implode("\n", $b)))
            );
        }

        return $differences;
    }

    /** @return list<string> one normalized line per effect */
    private function effects(CaseResult $result, string $kind): array
    {
        if (! isset($result->effects[$kind])) {
            return [];
        }

        return array_map(function ($effect) {
            $text = is_string($effect) ? $effect : (string) json_encode($effect, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            return str_replace("\n", '⏎', $this->normalizer->text($text));
        }, array_values($result->effects[$kind]));
    }

    private static function failed(CaseResult $result): bool
    {
        if ($result->status === 0 || $result->status >= 500) {
            return true;
        }

        foreach ($result->errors as $error) {
            if (isset($error['type']) && self::errorSeverity((string) $error['type']) === Difference::CRITICAL) {
                return true;
            }
        }

        return false;
    }

    private static function errorSeverity(string $type): int
    {
        if (in_array($type, ['fatal', 'no_response', 'exception'], true)) {
            return Difference::CRITICAL;
        }

        if (in_array($type, ['deprecated', 'user_deprecated', 'strict'], true)) {
            return Difference::LOW;
        }

        return Difference::MEDIUM;
    }

    /**
     * @return array{0: mixed}|null the decoded document, or null when the text is not JSON
     */
    private static function json(string $text): ?array
    {
        $trimmed = ltrim($text);

        if ($trimmed === '' || ($trimmed[0] !== '{' && $trimmed[0] !== '[')) {
            return null;
        }

        $decoded = json_decode($text, true);

        return json_last_error() === JSON_ERROR_NONE ? [$decoded] : null;
    }

    private static function status(int $status): string
    {
        return $status === 0 ? 'no response' : (string) $status;
    }

    private static function shorten(string $text, int $max): string
    {
        $text = (string) preg_replace('/\s+/', ' ', $text);

        return strlen($text) > $max ? substr($text, 0, $max).'…' : $text;
    }
}
