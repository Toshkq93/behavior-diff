<?php

namespace Toshkq93\BehaviorDiff\Discovery;

/**
 * Something that can be requested: a PHP file, a route.
 */
final class Endpoint
{
    /** @var string */
    public $method;

    /** @var string URI, path parameters as {name}: /posts/{post} */
    public $uri;

    /** @var array<string, Param> */
    public $params = [];

    /** @var list<string|int|null> Users to send the requests as; null is a guest */
    public $users;

    /** @var string Where the endpoint was found: file, controller action */
    public $source;

    /**
     * @param list<Param>           $params
     * @param list<string|int|null> $users
     */
    public function __construct(string $method, string $uri, array $params = [], array $users = [null], string $source = '')
    {
        $this->method = strtoupper($method);
        $this->uri = $uri;
        $this->users = $users === [] ? [null] : $users;
        $this->source = $source;

        foreach ($params as $param) {
            $this->params[$param->in.':'.$param->name] = $param;
        }
    }

    public function name(): string
    {
        return $this->method.' '.$this->uri;
    }

    /** @return list<Param> */
    public function paramsIn(string $in): array
    {
        return array_values(array_filter($this->params, function (Param $param) use ($in) {
            return $param->in === $in;
        }));
    }
}
