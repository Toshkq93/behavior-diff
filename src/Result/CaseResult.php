<?php

namespace Toshkq93\BehaviorDiff\Result;

/**
 * What one version of the application did for one case.
 */
final class CaseResult
{
    /** @var string */
    public $id;

    /** @var int 0 when no response was received */
    public $status;

    /** @var array<string, string> lower-case header name => value */
    public $headers;

    /** @var string */
    public $body;

    /** @var list<array{type: string, message: string, file?: string, line?: int}> PHP errors, warnings, deprecations, uncaught exceptions */
    public $errors;

    /** @var array<string, list<mixed>> side effects by kind: mail, db, http, job, ... */
    public $effects;

    /** @var float */
    public $durationMs;

    /**
     * @param array<string, string>      $headers
     * @param list<array<string, mixed>> $errors
     * @param array<string, list<mixed>> $effects
     */
    public function __construct(
        string $id,
        int $status,
        array $headers = [],
        string $body = '',
        array $errors = [],
        array $effects = [],
        float $durationMs = 0.0
    ) {
        $this->id = $id;
        $this->status = $status;
        $this->headers = array_change_key_case($headers, CASE_LOWER);
        $this->body = $body;
        $this->errors = $errors;
        $this->effects = array_filter($effects, function ($items) {
            return $items !== [];
        });
        $this->durationMs = $durationMs;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $binary = ! preg_match('//u', $this->body);

        return [
            'id' => $this->id,
            'status' => $this->status,
            'headers' => $this->headers,
            'body' => $binary ? base64_encode($this->body) : $this->body,
            'body_encoding' => $binary ? 'base64' : 'text',
            'errors' => $this->errors,
            'effects' => (object) $this->effects,
            'duration_ms' => round($this->durationMs, 1),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $body = isset($data['body']) ? (string) $data['body'] : '';

        if (isset($data['body_encoding']) && $data['body_encoding'] === 'base64') {
            $body = (string) base64_decode($body, true);
        }

        return new self(
            (string) $data['id'],
            isset($data['status']) ? (int) $data['status'] : 0,
            isset($data['headers']) ? (array) $data['headers'] : [],
            $body,
            isset($data['errors']) ? (array) $data['errors'] : [],
            isset($data['effects']) ? (array) $data['effects'] : [],
            isset($data['duration_ms']) ? (float) $data['duration_ms'] : 0.0
        );
    }
}
