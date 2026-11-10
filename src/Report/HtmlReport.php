<?php

namespace Toshkq93\BehaviorDiff\Report;

use Toshkq93\BehaviorDiff\Diff\Comparison;
use Toshkq93\BehaviorDiff\Diff\Difference;

/**
 * Self-contained HTML report: one file, no external assets.
 */
final class HtmlReport
{
    public function render(Summary $summary): string
    {
        $old = isset($summary->oldMeta['php']) ? 'PHP '.$summary->oldMeta['php'] : 'old';
        $new = isset($summary->newMeta['php']) ? 'PHP '.$summary->newMeta['php'] : 'new';
        $percent = $summary->total > 0 ? round($summary->identical * 100 / $summary->total, 1) : 0;

        $tiles = '';

        foreach ([Difference::CRITICAL, Difference::HIGH, Difference::MEDIUM, Difference::LOW] as $severity) {
            $name = Difference::NAMES[$severity];
            $tiles .= '<button class="tile sev-'.$name.'" data-filter="'.$name.'"><b>'.$summary->bySeverity[$severity].'</b><span>'.$name.'</span></button>';
        }

        $groups = '';

        foreach ($summary->groups as $endpoint => $comparisons) {
            $worst = Difference::NAMES[$comparisons[0]->severity()];
            $groups .= '<section class="endpoint" data-severity="'.$worst.'"><h2><span class="badge sev-'.$worst.'">'.$worst.'</span>'
                .self::e($endpoint).' <small>'.count($comparisons).' '.(count($comparisons) === 1 ? 'case' : 'cases').'</small></h2>';

            foreach ($comparisons as $comparison) {
                $groups .= $this->comparison($comparison);
            }

            $groups .= '</section>';
        }

        if ($groups === '') {
            $groups = '<p class="ok">No differences found.</p>';
        }

        $unstable = $summary->unstable > 0
            ? '<p class="warn">'.$summary->unstable.' cases answered differently on two runs of the old version; their volatile parts were ignored.</p>'
            : '';

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<title>Behavior diff: '.self::e($old).' → '.self::e($new).'</title><style>'.self::css().'</style></head><body><main>'
            .'<header><h1>Behavior diff</h1><p class="versions">'.self::e($old).' → '.self::e($new).'</p></header>'
            .'<p class="stats">'.$summary->total.' cases on '.$summary->endpoints.' endpoints · <b>'.$summary->identical.'</b> identical ('.$percent.'%)</p>'
            .'<div class="tiles">'.$tiles.'<button class="tile all" data-filter="">all</button></div>'.$unstable
            .$groups.'</main><script>'.self::js().'</script></body></html>'."\n";
    }

    private function comparison(Comparison $comparison): string
    {
        $case = $comparison->case;
        $severity = Difference::NAMES[$comparison->severity()];
        $items = '';

        foreach ($comparison->differences as $difference) {
            $items .= '<li><span class="badge sev-'.$difference->severityName().'">'.$difference->severityName().'</span> '.self::e($difference->title)
                .($difference->details !== '' ? '<pre>'.self::diffLines($difference->details).'</pre>' : '').'</li>';
        }

        $request = $case->method.' '.$case->target();

        if ($case->body !== []) {
            $request .= "\n\n".json_encode($case->body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $bodies = '';

        if ($comparison->old !== null && $comparison->new !== null) {
            $bodies = '<details><summary>Responses</summary><div class="bodies">'
                .'<div><h4>old · '.$comparison->old->status.'</h4><pre>'.self::e(self::cut($comparison->old->body)).'</pre></div>'
                .'<div><h4>new · '.$comparison->new->status.'</h4><pre>'.self::e(self::cut($comparison->new->body)).'</pre></div>'
                .'</div></details>';
        }

        return '<details class="case" data-severity="'.$severity.'"><summary><span class="badge sev-'.$severity.'">'.$severity.'</span>'
            .'<code>'.self::e($case->title()).'</code> <small>'.self::e($case->label).' · '.self::e($case->id).($comparison->unstable ? ' · unstable' : '').'</small></summary>'
            .'<ul>'.$items.'</ul>'
            .'<details><summary>Request</summary><pre>'.self::e($request).'</pre></details>'
            .$bodies.'</details>';
    }

    private static function diffLines(string $details): string
    {
        $lines = [];

        foreach (explode("\n", $details) as $line) {
            $class = strpos($line, '- ') === 0 ? 'del' : (strpos($line, '+ ') === 0 ? 'ins' : '');
            $lines[] = $class !== '' ? '<span class="'.$class.'">'.self::e($line).'</span>' : self::e($line);
        }

        return implode("\n", $lines);
    }

    private static function cut(string $body): string
    {
        return strlen($body) > 20000 ? substr($body, 0, 20000)."\n… (".strlen($body).' bytes)' : $body;
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function css(): string
    {
        return ':root{--bg:#fff;--fg:#1d1f23;--muted:#6b7079;--line:#e3e5e8;--card:#f7f8fa;--crit:#b3261e;--high:#d0491f;--med:#a86b00;--low:#2b6cb0;--ins:#e6f4ea;--del:#fdecea}'
            .'@media (prefers-color-scheme:dark){:root{--bg:#16181c;--fg:#e6e7ea;--muted:#9aa0a8;--line:#2c3036;--card:#1e2126;--crit:#ff6b60;--high:#ff8a5c;--med:#e0b050;--low:#6aa6ff;--ins:#183a24;--del:#43201d}}'
            .'*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--fg);font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}'
            .'main{max-width:1100px;margin:0 auto;padding:24px 16px 64px}h1{margin:0;font-size:22px}.versions{margin:2px 0 0;color:var(--muted)}'
            .'.stats{margin:16px 0}.tiles{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}'
            .'.tile{border:1px solid var(--line);background:var(--card);color:var(--fg);border-radius:8px;padding:8px 14px;cursor:pointer;display:flex;gap:8px;align-items:baseline;font:inherit}'
            .'.tile b{font-size:18px}.tile.active{outline:2px solid var(--fg)}'
            .'.endpoint{margin-top:20px}.endpoint h2{font-size:15px;margin:0 0 8px;display:flex;gap:8px;align-items:center;flex-wrap:wrap}.endpoint h2 small,.case small{color:var(--muted);font-weight:normal}'
            .'.case{border:1px solid var(--line);border-radius:8px;margin:6px 0;background:var(--card)}.case>summary{padding:8px 12px;cursor:pointer;display:flex;gap:8px;align-items:center;flex-wrap:wrap}'
            .'.case>summary code{word-break:break-all}.case ul{margin:0;padding:4px 12px 8px 32px}.case li{margin:6px 0}.case details{padding:0 12px 8px}'
            .'pre{background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:8px;overflow:auto;max-height:420px;font:12px/1.45 ui-monospace,Menlo,monospace;white-space:pre-wrap;word-break:break-all}'
            .'.ins{background:var(--ins);display:block}.del{background:var(--del);display:block}'
            .'.badge{font-size:11px;text-transform:uppercase;letter-spacing:.04em;padding:1px 6px;border-radius:4px;color:#fff;font-weight:600}'
            .'.sev-critical.badge{background:var(--crit)}.sev-high.badge{background:var(--high)}.sev-medium.badge{background:var(--med)}.sev-low.badge{background:var(--low)}'
            .'.tile.sev-critical b{color:var(--crit)}.tile.sev-high b{color:var(--high)}.tile.sev-medium b{color:var(--med)}.tile.sev-low b{color:var(--low)}'
            .'.bodies{display:grid;grid-template-columns:1fr 1fr;gap:8px}@media (max-width:700px){.bodies{grid-template-columns:1fr}}.bodies h4{margin:4px 0}'
            .'.ok{color:#2e7d32;font-weight:600}.warn{color:var(--med)}.hidden{display:none}';
    }

    private static function js(): string
    {
        return 'document.querySelectorAll(".tile").forEach(function(t){t.addEventListener("click",function(){'
            .'var f=t.dataset.filter;document.querySelectorAll(".tile").forEach(function(x){x.classList.toggle("active",x===t&&f!=="")});'
            .'document.querySelectorAll(".case").forEach(function(c){c.classList.toggle("hidden",f!==""&&c.dataset.severity!==f)});'
            .'document.querySelectorAll(".endpoint").forEach(function(s){s.classList.toggle("hidden",!s.querySelector(".case:not(.hidden)"))});});});';
    }
}
