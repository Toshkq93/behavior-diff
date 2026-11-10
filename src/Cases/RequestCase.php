<?php

namespace Toshkq93\BehaviorDiff\Cases;

/**
 * One request to run on both versions of the application.
 *
 * Cases with the same scenario share cookies and run in their file order,
 * so a scenario can log in first and then call protected pages.
 */
final class RequestCase
{
    /** @var string */
    public $id;

    /** @var string */
    public $method;

    /** @var string Path without the query string: /user.php, /posts/1 */
    public $uri;

    /** @var array<string, mixed> */
    public $query;

    /** @var array<string, mixed> */
    public $body;

    /** @var array<string, string> */
    public $headers;

    /** @var string|int|null User the request is sent as (adapters decide what it means) */
    public $user;

    /** @var string|null */
    public $scenario;

    /** @var string Human readable description of the variant: "id=abc" */
    public $label;

    /** @var string Endpoint the case was generated for: "GET /user.php" */
    public $endpoint;

    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers
     * @param string|int|null       $user
     */
    public function __construct(
        string $id,
        string $method,
        string $uri,
        array $query = [],
        array $body = [],
        array $headers = [],
        $user = null,
        ?string $scenario = null,
        string $label = '',
        string $endpoint = ''
    ) {
        $this->id = $id;
        $this->method = strtoupper($method);
        $this->uri = $uri;
        $this->query = $query;
        $this->body = $body;
        $this->headers = $headers;
        $this->user = $user;
        $this->scenario = $scenario;
        $this->label = $label;
        $this->endpoint = $endpoint !== '' ? $endpoint : $this->method.' '.$uri;
    }

    public function target(): string
    {
        return $this->query === [] ? $this->uri : $this->uri.'?'.http_build_query($this->query);
    }

    public function title(): string
    {
        $title = $this->method.' '.$this->target();

        return $this->user !== null ? $title.' (as '.$this->user.')' : $title;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'id' => $this->id,
            'endpoint' => $this->endpoint,
            'label' => $this->label,
            'method' => $this->method,
            'uri' => $this->uri,
            'query' => $this->query,
            'body' => $this->body,
            'headers' => $this->headers,
            'user' => $this->user,
            'scenario' => $this->scenario,
        ], function ($value) {
            return $value !== null && $value !== [] && $value !== '';
        });
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        foreach (['id', 'method', 'uri'] as $key) {
            if (! isset($data[$key]) || ! is_string($data[$key])) {
                throw new \InvalidArgumentException("Case is missing the [{$key}] field: ".json_encode($data));
            }
        }

        return new self(
            $data['id'],
            $data['method'],
            $data['uri'],
            isset($data['query']) ? (array) $data['query'] : [],
            isset($data['body']) ? (array) $data['body'] : [],
            isset($data['headers']) ? (array) $data['headers'] : [],
            isset($data['user']) ? $data['user'] : null,
            isset($data['scenario']) ? (string) $data['scenario'] : null,
            isset($data['label']) ? (string) $data['label'] : '',
            isset($data['endpoint']) ? (string) $data['endpoint'] : ''
        );
    }
}
