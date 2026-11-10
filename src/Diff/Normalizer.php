<?php

namespace Toshkq93\BehaviorDiff\Diff;

/**
 * Removes what is expected to differ between two runs before comparing:
 * CSRF tokens, session ids, the server address, absolute paths of the
 * two code bases, plus any pattern from the config.
 */
final class Normalizer
{
    const DEFAULT_MASKS = [
        // <input type="hidden" name="_token" value="...">, either attribute order
        '/(name=["\'](?:_token|_csrf[\w-]*|csrf[\w-]*|authenticity_token|__RequestVerificationToken)["\'][^>]*?value=["\'])[^"\']*/i' => '$1*',
        '/(value=["\'])[^"\']*(["\'][^>]*?name=["\'](?:_token|_csrf[\w-]*|csrf[\w-]*)["\'])/i' => '$1*$2',
        // <meta name="csrf-token" content="...">
        '/(<meta[^>]+name=["\']csrf[\w-]*["\'][^>]+content=["\'])[^"\']*/i' => '$1*',
        '/("(?:_token|csrf_token|csrfToken|xsrf_token)"\s*:\s*")[^"]*/' => '$1*',
        '/\b(PHPSESSID|laravel_session|XSRF-TOKEN|[a-z_]*_session)=[^;\s&"]+/i' => '$1=*',
        '#https?://(?:127\.0\.0\.1|localhost)(?::\d+)?#' => 'http://app',
    ];

    /** @var array<string, string> */
    private $custom;

    /** @var array<string, string> */
    private $masks;

    /** @var list<string> */
    private $paths;

    /** @var list<int> start times of the compared runs */
    private $clock;

    /** @var list<string> PHP versions of the compared runs */
    private $versions = [];

    /**
     * Date-times this close to the start of a run are "now", not data.
     * Wide enough to absorb a different time zone of the application.
     */
    const NOW_WINDOW = 15 * 3600;

    /**
     * @param array<string, string> $masks regex => replacement, applied after the default ones
     * @param list<string>          $paths absolute paths of the code bases, removed from the output
     * @param list<int>             $clock start times of the runs: date-times near them are masked
     */
    public function __construct(array $masks = [], array $paths = [], array $clock = [])
    {
        $this->custom = $masks;
        $this->clock = $clock;
        $this->masks = array_merge(self::DEFAULT_MASKS, $masks);
        $this->paths = array_values(array_filter(array_map(function ($path) {
            return rtrim(str_replace('\\', '/', (string) $path), '/');
        }, $paths), function ($path) {
            return $path !== '';
        }));

        // Longest first, so /app-new is removed before /app.
        usort($this->paths, function ($a, $b) {
            return strlen($b) <=> strlen($a);
        });
    }

    /**
     * @param list<string> $paths
     */
    public function withPaths(array $paths): self
    {
        $copy = new self($this->custom, array_merge($this->paths, $paths), $this->clock);
        $copy->versions = $this->versions;

        return $copy;
    }

    /**
     * @param list<int> $timestamps
     */
    public function withClock(array $timestamps): self
    {
        $copy = new self($this->custom, $this->paths, array_values(array_unique(array_merge($this->clock, $timestamps))));
        $copy->versions = $this->versions;

        return $copy;
    }

    /**
     * Version strings of the compared runtimes (8.1.34) are expected to differ.
     *
     * @param list<string> $versions
     */
    public function withVersions(array $versions): self
    {
        $copy = new self($this->custom, $this->paths, $this->clock);
        $copy->versions = array_values(array_unique(array_filter(array_merge($this->versions, $versions))));

        return $copy;
    }

    /**
     * Everything the run metadata tells about expected differences:
     * code base paths, run times (unless $keepTime) and PHP versions.
     *
     * @param list<array<string, mixed>> $metas the `meta` of each compared run
     */
    public function forRuns(array $metas, bool $keepTime = false): self
    {
        $paths = [];
        $clock = [];
        $versions = [];

        foreach ($metas as $meta) {
            if (isset($meta['root']) && is_string($meta['root'])) {
                $paths[] = $meta['root'];
            }

            if (! $keepTime && isset($meta['date']) && ($time = strtotime((string) $meta['date'])) !== false) {
                $clock[] = $time;
            }

            if (isset($meta['php']) && is_string($meta['php'])) {
                $versions[] = $meta['php'];
            }
        }

        $versions = count(array_unique($versions)) > 1 ? $versions : [];

        return $this->withPaths($paths)->withClock($clock)->withVersions($versions);
    }

    public function text(string $text): string
    {
        $text = str_replace("\r\n", "\n", $text);

        foreach ($this->paths as $path) {
            $text = str_replace([$path.'/', $path], ['', ''], $text);
        }

        foreach ($this->versions as $version) {
            $text = (string) preg_replace('/(?<![\d.])'.preg_quote($version, '/').'(?![\d.])/', '{php}', $text);
        }

        foreach ($this->masks as $pattern => $replacement) {
            $result = @preg_replace($pattern, $replacement, $text);

            if ($result !== null) {
                $text = $result;
            }
        }

        if ($this->clock !== []) {
            $text = $this->maskNow($text);
        }

        return (string) preg_replace('/[ \t]+$/m', '', $text);
    }

    /**
     * 2026-11-04 09:05:43, 2026-11-04T09:05:43.123+00:00, 04.11.2026 09:05, 1793782743
     * become {now} when they are within NOW_WINDOW of a run start.
     */
    private function maskNow(string $text): string
    {
        $patterns = [
            '/\b\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?/',
            '/\b\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}(?::\d{2})?/',
            '/\b\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}(?::\d{2})?/',
            '/(?<![\d.])1\d{9}(?:\.\d+)?(?![\d.])/',
        ];

        foreach ($patterns as $pattern) {
            $result = preg_replace_callback($pattern, function (array $m) {
                $time = preg_match('/^\d+(?:\.\d+)?$/', $m[0]) ? (int) $m[0] : strtotime($m[0]);

                if ($time === false) {
                    return $m[0];
                }

                foreach ($this->clock as $now) {
                    if (abs($time - $now) <= self::NOW_WINDOW) {
                        return '{now}';
                    }
                }

                return $m[0];
            }, $text);

            if ($result !== null) {
                $text = $result;
            }
        }

        return $text;
    }

    /**
     * Error messages compared by meaning: no paths, no line numbers.
     */
    public function errorSignature(array $error): string
    {
        $message = $this->text(isset($error['message']) ? (string) $error['message'] : '');
        $message = (string) preg_replace('/\b(on line|line) \d+/', '$1 N', $message);
        $message = (string) preg_replace('/(\.php)(?::|\()\d+\)?/', '$1:N', $message);

        return (isset($error['type']) ? $error['type'] : 'error').': '.$message;
    }
}
