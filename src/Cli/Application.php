<?php

namespace Toshkq93\BehaviorDiff\Cli;

use Toshkq93\BehaviorDiff\Cases\CaseFile;
use Toshkq93\BehaviorDiff\Cases\RequestCase;
use Toshkq93\BehaviorDiff\Config;
use Toshkq93\BehaviorDiff\Diff\Differ;
use Toshkq93\BehaviorDiff\Diff\Difference;
use Toshkq93\BehaviorDiff\Report\ConsoleReport;
use Toshkq93\BehaviorDiff\Report\HtmlReport;
use Toshkq93\BehaviorDiff\Report\Summary;
use Toshkq93\BehaviorDiff\Result\CaseResult;
use Toshkq93\BehaviorDiff\Result\ResultFile;

/**
 * behavior-diff command line: init, scan, run, diff.
 */
final class Application
{
    const VERSION = '0.1.0';

    /** @var resource */
    private $stdout;

    /** @var resource */
    private $stderr;

    /**
     * @param resource|null $stdout
     * @param resource|null $stderr
     */
    public function __construct($stdout = null, $stderr = null)
    {
        $this->stdout = $stdout !== null ? $stdout : STDOUT;
        $this->stderr = $stderr !== null ? $stderr : STDERR;
    }

    /**
     * @param list<string> $argv without the script name
     */
    public function run(array $argv): int
    {
        list($command, $arguments, $options) = self::parse($argv);

        try {
            switch ($command) {
                case 'init':
                    return $this->init($options);
                case 'scan':
                    return $this->scan($options);
                case 'run':
                    return $this->runCases($options);
                case 'diff':
                    return $this->diff($arguments, $options);
                case 'version':
                case '--version':
                    $this->out('behavior-diff '.self::VERSION);

                    return 0;
                case '':
                case 'help':
                case '--help':
                    $this->out(self::help());

                    return 0;
                default:
                    $this->err("Unknown command [{$command}].\n\n".self::help());

                    return 2;
            }
        } catch (\Exception $e) {
            $this->err('Error: '.$e->getMessage());

            return 2;
        }
    }

    /** @param array<string, string|bool> $options */
    private function init(array $options): int
    {
        $path = getcwd().'/'.Config::FILE;

        if (is_file($path) && empty($options['force'])) {
            $this->err(Config::FILE.' already exists (use --force to overwrite).');

            return 1;
        }

        file_put_contents($path, Config::template());
        $this->out('Created '.Config::FILE.'. Set the document root, then run `behavior-diff scan`.');

        return 0;
    }

    /** @param array<string, string|bool> $options */
    private function scan(array $options): int
    {
        $config = Config::load(self::option($options, 'config'));
        $endpoints = $config->discovery()->discover();
        $cases = $config->caseBuilder()->build($endpoints);
        $path = self::option($options, 'out') !== null ? (string) self::option($options, 'out') : $config->casesPath();

        if (is_file($path) && empty($options['force'])) {
            // Keep cases written by hand (no endpoint generated them), replace the generated ones.
            $manual = array_filter(CaseFile::read($path), function (RequestCase $case) {
                return $case->label === '' || $case->scenario !== null;
            });
            $cases = array_merge($cases, array_values($manual));
        }

        CaseFile::write($path, $cases);

        foreach ($endpoints as $endpoint) {
            $params = array_map(function ($param) {
                return $param->name.':'.$param->type;
            }, array_values($endpoint->params));

            $this->out(sprintf('  %-40s %s', $endpoint->name(), implode(', ', $params)));
        }

        $this->out(sprintf("\n%d endpoints, %d cases → %s", count($endpoints), count($cases), $path));

        return 0;
    }

    /** @param array<string, string|bool> $options */
    private function runCases(array $options): int
    {
        $config = Config::load(self::option($options, 'config'));
        $out = self::option($options, 'out');

        if ($out === null) {
            $this->err('Missing --out=<file>: where to write the results (e.g. behavior-diff/old.jsonl).');

            return 2;
        }

        $cases = CaseFile::read(self::option($options, 'cases') !== null ? (string) self::option($options, 'cases') : $config->casesPath());

        if (($only = self::option($options, 'only')) !== null) {
            $cases = array_values(array_filter($cases, function (RequestCase $case) use ($only) {
                return fnmatch((string) $only, $case->endpoint) || $case->id === $only;
            }));
        }

        $results = new ResultFile((string) $out, [
            'label' => self::option($options, 'label'),
            'root' => $config->path('.'),
        ]);
        $total = count($cases);
        $done = 0;
        $quiet = ! empty($options['quiet']);

        try {
            $config->runner()->run($cases, $results, function (RequestCase $case, CaseResult $result) use (&$done, $total, $quiet) {
                $done++;

                if (! $quiet) {
                    $errors = count($result->errors) > 0 ? '  '.count($result->errors).' errors' : '';
                    $this->out(sprintf('[%d/%d] %d %s%s', $done, $total, $result->status, $case->title(), $errors));
                }
            });
        } finally {
            $results->close();
        }

        $this->out("\n{$done} cases on PHP ".PHP_VERSION." → {$out}");

        return 0;
    }

    /**
     * @param list<string>               $arguments
     * @param array<string, string|bool> $options
     */
    private function diff(array $arguments, array $options): int
    {
        if (count($arguments) !== 2) {
            $this->err('Usage: behavior-diff diff <old.jsonl> <new.jsonl> [--noise=<old-2.jsonl>] [--html=<report.html>]');

            return 2;
        }

        $configPath = self::option($options, 'config');
        $config = $configPath !== null || is_file(getcwd().'/'.Config::FILE) ? Config::load($configPath) : null;
        $casesPath = self::option($options, 'cases') !== null ? (string) self::option($options, 'cases') : ($config !== null ? $config->casesPath() : null);

        $old = ResultFile::read($arguments[0]);
        $new = ResultFile::read($arguments[1]);
        $noise = self::option($options, 'noise') !== null ? ResultFile::read((string) self::option($options, 'noise')) : null;

        $cases = $casesPath !== null && is_file($casesPath)
            ? CaseFile::read($casesPath)
            : self::casesFromResults($old['results'], $new['results']);

        $normalizer = $config !== null ? $config->normalizer() : new \Toshkq93\BehaviorDiff\Diff\Normalizer();
        $normalizer = $normalizer->forRuns(
            array_filter([$old['meta'], $new['meta'], $noise !== null ? $noise['meta'] : null]),
            ! empty($options['keep-time'])
        );

        $differ = new Differ($normalizer);
        $summary = new Summary(
            $differ->compare($cases, $old['results'], $new['results'], $noise !== null ? $noise['results'] : null),
            $old['meta'],
            $new['meta']
        );

        $colors = empty($options['no-colors']) && function_exists('posix_isatty') && @posix_isatty($this->stdout);
        fwrite($this->stdout, (new ConsoleReport($colors))->render($summary));

        if (($html = self::option($options, 'html')) !== null) {
            CaseFile::ensureDirectory((string) $html);
            file_put_contents((string) $html, (new HtmlReport())->render($summary));
            $this->out("\nHTML report: {$html}");
        }

        $failOn = self::option($options, 'fail-on');
        $levels = array_flip(Difference::NAMES);
        $threshold = $failOn !== null && isset($levels[$failOn]) ? $levels[$failOn] : Difference::MEDIUM;

        return $failOn === 'never' ? 0 : ($summary->failed($threshold) ? 1 : 0);
    }

    /**
     * Without a cases file the report still works, with less context.
     *
     * @param array<string, CaseResult> $old
     * @param array<string, CaseResult> $new
     * @return list<RequestCase>
     */
    private static function casesFromResults(array $old, array $new): array
    {
        $cases = [];

        foreach (array_keys($old + $new) as $id) {
            $cases[] = new RequestCase((string) $id, 'GET', '?', [], [], [], null, null, '', '(unknown endpoint)');
        }

        return $cases;
    }

    /**
     * @param list<string> $argv
     * @return array{0: string, 1: list<string>, 2: array<string, string|bool>}
     */
    public static function parse(array $argv): array
    {
        $command = '';
        $arguments = [];
        $options = [];

        foreach ($argv as $arg) {
            if (strpos($arg, '--') === 0 && $arg !== '--help' && $arg !== '--version') {
                $parts = explode('=', substr($arg, 2), 2);
                $options[$parts[0]] = isset($parts[1]) ? $parts[1] : true;
            } elseif ($command === '') {
                $command = $arg;
            } else {
                $arguments[] = $arg;
            }
        }

        return [$command, $arguments, $options];
    }

    /**
     * @param array<string, string|bool> $options
     */
    private static function option(array $options, string $name): ?string
    {
        return isset($options[$name]) && is_string($options[$name]) && $options[$name] !== '' ? $options[$name] : null;
    }

    private function out(string $line): void
    {
        fwrite($this->stdout, $line."\n");
    }

    private function err(string $line): void
    {
        fwrite($this->stderr, $line."\n");
    }

    public static function help(): string
    {
        return <<<'TEXT'
behavior-diff — checks that a PHP application behaves the same after an upgrade.

Usage:
  behavior-diff init                      Create behavior-diff.php
  behavior-diff scan                      Find endpoints and write the cases file
  behavior-diff run --out=<file>          Run the cases against the application, save the results
  behavior-diff diff <old> <new>          Compare two runs and print the report

Options:
  --config=<file>        Config file (default: ./behavior-diff.php)
  --cases=<file>         Cases file (default: from the config)
  --only=<pattern>       run: only endpoints matching the pattern ("GET /admin/*") or one case id
  --label=<text>         run: free text stored with the results
  --quiet                run: no progress output
  --noise=<file>         diff: a second run of the OLD version; what differs there is ignored
  --html=<file>          diff: also write an HTML report
  --fail-on=<level>      diff: exit with 1 from this level: critical, high, medium (default), low, never
  --keep-time            diff: compare date-times close to the run time too (masked as {now} by default)
  --no-colors            diff: plain output
  --force                init, scan: overwrite (scan: drop hand-written cases too)

Typical upgrade check:
  php7.4 vendor/bin/behavior-diff run --out=behavior-diff/old.jsonl
  php7.4 vendor/bin/behavior-diff run --out=behavior-diff/old-2.jsonl
  php8.3 vendor/bin/behavior-diff run --out=behavior-diff/new.jsonl
  vendor/bin/behavior-diff diff behavior-diff/old.jsonl behavior-diff/new.jsonl --noise=behavior-diff/old-2.jsonl --html=behavior-diff/report.html
TEXT;
    }
}
