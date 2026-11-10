<?php

namespace Toshkq93\BehaviorDiff\Runner;

use Toshkq93\BehaviorDiff\Cases\RequestCase;

/**
 * Sends a case over HTTP with PHP streams (no ext-curl needed).
 * Redirects are not followed: the redirect itself is the behaviour to compare.
 */
final class HttpClient
{
    /** @var string */
    private $baseUrl;

    /** @var float */
    private $timeout;

    public function __construct(string $baseUrl, float $timeout = 30.0)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;
    }

    /**
     * @param array<string, string> $extraHeaders
     * @return array{status: int, headers: array<string, string>, cookies: list<string>, body: string, error: string|null}
     */
    public function send(RequestCase $case, array $extraHeaders = []): array
    {
        $headers = array_change_key_case($case->headers + $extraHeaders, CASE_LOWER);
        $content = null;

        if ($case->body !== [] || in_array($case->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            if (isset($headers['content-type']) && strpos($headers['content-type'], 'json') !== false) {
                $content = (string) json_encode($case->body);
            } else {
                $headers['content-type'] = 'application/x-www-form-urlencoded';
                $content = http_build_query($case->body);
            }

            $headers['content-length'] = (string) strlen($content);
        }

        $headers['connection'] = 'close';
        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = $name.': '.$value;
        }

        $context = stream_context_create(['http' => array_filter([
            'method' => $case->method,
            'header' => implode("\r\n", $lines),
            'content' => $content,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 1,
            'timeout' => $this->timeout,
            'protocol_version' => 1.1,
        ], function ($value) {
            return $value !== null;
        })]);

        $http_response_header = [];
        $error = null;

        set_error_handler(function ($no, $message) use (&$error) {
            $error = $message;

            return true;
        });

        try {
            $body = file_get_contents($this->baseUrl.$case->target(), false, $context);
        } finally {
            restore_error_handler();
        }

        // PHP 8.4+ has a function; the magic variable is deprecated in 8.5.
        $raw = function_exists('http_get_last_response_headers')
            ? (array) http_get_last_response_headers()
            : $http_response_header;

        if ($body === false || $raw === []) {
            return ['status' => 0, 'headers' => [], 'cookies' => [], 'body' => '', 'error' => $error !== null ? $error : 'No response.'];
        }

        return self::parse($raw, (string) $body);
    }

    /**
     * @param list<string> $raw
     * @return array{status: int, headers: array<string, string>, cookies: list<string>, body: string, error: null}
     */
    private static function parse(array $raw, string $body): array
    {
        $status = 0;
        $headers = [];
        $cookies = [];

        foreach ($raw as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                // A new status line starts a new response block (100 Continue, ...).
                $status = (int) $m[1];
                $headers = [];
                $cookies = [];
                continue;
            }

            $parts = explode(':', $line, 2);

            if (count($parts) !== 2) {
                continue;
            }

            $name = strtolower(trim($parts[0]));
            $value = trim($parts[1]);

            if ($name === 'set-cookie') {
                $cookies[] = $value;
            }

            $headers[$name] = isset($headers[$name]) ? $headers[$name]."\n".$value : $value;
        }

        return ['status' => $status, 'headers' => $headers, 'cookies' => $cookies, 'body' => $body, 'error' => null];
    }
}
