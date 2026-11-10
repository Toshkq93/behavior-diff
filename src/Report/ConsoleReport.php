<?php

namespace Toshkq93\BehaviorDiff\Report;

use Toshkq93\BehaviorDiff\Diff\Comparison;
use Toshkq93\BehaviorDiff\Diff\Difference;

/**
 * Plain-text report for the terminal and CI logs.
 */
final class ConsoleReport
{
    /** @var bool */
    private $colors;

    /** @var int */
    private $maxCasesPerEndpoint;

    public function __construct(bool $colors = false, int $maxCasesPerEndpoint = 5)
    {
        $this->colors = $colors;
        $this->maxCasesPerEndpoint = $maxCasesPerEndpoint;
    }

    public function render(Summary $summary): string
    {
        $out = [];
        $out[] = $this->bold('Behavior diff').'  '.$this->versions($summary);
        $out[] = '';
        $out[] = sprintf(
            'Cases: %d on %d endpoints   identical: %d (%s)',
            $summary->total,
            $summary->endpoints,
            $summary->identical,
            $summary->total > 0 ? round($summary->identical * 100 / $summary->total, 1).'%' : '-'
        );

        $parts = [];

        foreach ([Difference::CRITICAL, Difference::HIGH, Difference::MEDIUM, Difference::LOW] as $severity) {
            $parts[] = $this->severity($severity, Difference::NAMES[$severity].': '.$summary->bySeverity[$severity]);
        }

        $out[] = 'Different: '.implode('   ', $parts);

        if ($summary->unstable > 0) {
            $out[] = $this->color('33', "Unstable: {$summary->unstable} cases answer differently on two runs of the old version");
        }

        foreach ($summary->groups as $endpoint => $comparisons) {
            $out[] = '';
            $out[] = $this->bold($endpoint).'  '.count($comparisons).' '.(count($comparisons) === 1 ? 'case' : 'cases');

            foreach (array_slice($comparisons, 0, $this->maxCasesPerEndpoint) as $comparison) {
                $out = array_merge($out, $this->comparison($comparison));
            }

            if (count($comparisons) > $this->maxCasesPerEndpoint) {
                $out[] = '  … '.(count($comparisons) - $this->maxCasesPerEndpoint).' more cases (see the HTML report)';
            }
        }

        if ($summary->groups === []) {
            $out[] = '';
            $out[] = $this->color('32', 'No differences found.');
        }

        return implode("\n", $out)."\n";
    }

    /** @return list<string> */
    private function comparison(Comparison $comparison): array
    {
        $case = $comparison->case;
        $out = ['  '.$case->title().'  '.$this->dim('['.$case->label.', '.$case->id.']').($comparison->unstable ? $this->color('33', ' unstable') : '')];

        foreach ($comparison->differences as $difference) {
            $out[] = '    '.$this->severity($difference->severity, strtoupper($difference->severityName())).' '.$difference->title;

            if ($difference->details !== '') {
                foreach (explode("\n", $difference->details) as $line) {
                    $out[] = '      '.$this->dim($line);
                }
            }
        }

        return $out;
    }

    private function versions(Summary $summary): string
    {
        $old = isset($summary->oldMeta['php']) ? 'PHP '.$summary->oldMeta['php'] : 'old';
        $new = isset($summary->newMeta['php']) ? 'PHP '.$summary->newMeta['php'] : 'new';

        return $old.' → '.$new;
    }

    private function severity(int $severity, string $text): string
    {
        $codes = [Difference::CRITICAL => '1;31', Difference::HIGH => '31', Difference::MEDIUM => '33', Difference::LOW => '36'];

        return $this->color($codes[$severity], $text);
    }

    private function bold(string $text): string
    {
        return $this->color('1', $text);
    }

    private function dim(string $text): string
    {
        return $this->color('2', $text);
    }

    private function color(string $code, string $text): string
    {
        return $this->colors ? "\033[{$code}m{$text}\033[0m" : $text;
    }
}
