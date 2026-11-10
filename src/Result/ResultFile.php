<?php

namespace Toshkq93\BehaviorDiff\Result;

use Toshkq93\BehaviorDiff\Cases\CaseFile;

/**
 * Results of one run: JSON lines, one CaseResult per line, plus a header
 * line with information about the run (PHP version, date).
 */
final class ResultFile
{
    /** @var resource */
    private $handle;

    /**
     * @param array<string, mixed> $meta
     */
    public function __construct(string $path, array $meta = [])
    {
        CaseFile::ensureDirectory($path);
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new \RuntimeException("Cannot write results to [{$path}].");
        }

        $this->handle = $handle;
        $this->line(['meta' => $meta + [
            'php' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'date' => date('c'),
        ]]);
    }

    public function add(CaseResult $result): void
    {
        $this->line($result->toArray());
    }

    public function close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /** @param array<string, mixed> $data */
    private function line(array $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        fwrite($this->handle, $json."\n");
    }

    /**
     * @return array{meta: array<string, mixed>, results: array<string, CaseResult>}
     */
    public static function read(string $path): array
    {
        if (! is_file($path)) {
            throw new \RuntimeException("Results file [{$path}] does not exist.");
        }

        $meta = [];
        $results = [];
        $handle = fopen($path, 'rb');

        while ($handle !== false && ($line = fgets($handle)) !== false) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $data = json_decode($line, true);

            if (! is_array($data)) {
                throw new \RuntimeException("Results file [{$path}] contains an invalid line.");
            }

            if (isset($data['meta'])) {
                $meta = (array) $data['meta'];
                continue;
            }

            $result = CaseResult::fromArray($data);
            $results[$result->id] = $result;
        }

        if ($handle !== false) {
            fclose($handle);
        }

        return ['meta' => $meta, 'results' => $results];
    }
}
