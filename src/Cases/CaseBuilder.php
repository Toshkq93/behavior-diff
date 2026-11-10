<?php

namespace Toshkq93\BehaviorDiff\Cases;

use Toshkq93\BehaviorDiff\Discovery\Endpoint;
use Toshkq93\BehaviorDiff\Discovery\Param;

/**
 * Turns endpoints into request cases.
 *
 * For each endpoint and user: one base request with every parameter set to
 * a valid value, then one request per parameter variant, the other
 * parameters keeping their valid values. Changing one thing at a time keeps
 * every difference traceable to a single input.
 */
final class CaseBuilder
{
    /** @var ValueGenerator */
    private $values;

    /** @var array<string, list<mixed>> parameter name => known values, from the config */
    private $knownValues;

    /** @var int */
    private $maxPerEndpoint;

    /**
     * @param array<string, list<mixed>> $knownValues
     */
    public function __construct(array $knownValues = [], int $maxPerEndpoint = 40, ?ValueGenerator $values = null)
    {
        $this->values = $values !== null ? $values : new ValueGenerator();
        $this->knownValues = $knownValues;
        $this->maxPerEndpoint = $maxPerEndpoint;
    }

    /**
     * @param list<Endpoint> $endpoints
     * @return list<RequestCase>
     */
    public function build(array $endpoints): array
    {
        $cases = [];

        foreach ($endpoints as $endpoint) {
            foreach ($this->buildEndpoint($endpoint) as $case) {
                $cases[$case->id] = $case;
            }
        }

        return array_values($cases);
    }

    /**
     * @return list<RequestCase>
     */
    public function buildEndpoint(Endpoint $endpoint): array
    {
        $params = array_map(function (Param $param) {
            if (isset($this->knownValues[$param->name]) && $param->values === []) {
                $param = clone $param;
                $param->values = array_values((array) $this->knownValues[$param->name]);
            }

            return $param;
        }, array_values($endpoint->params));

        $base = [];

        foreach ($params as $param) {
            $base[$param->in.':'.$param->name] = $this->values->valid($param);
        }

        $cases = [];

        foreach ($endpoint->users as $user) {
            $cases[] = $this->make($endpoint, $params, $base, $user, 'base');

            foreach ($params as $param) {
                foreach ($this->values->variants($param) as $label => $value) {
                    $values = $base;
                    $values[$param->in.':'.$param->name] = $value;
                    $cases[] = $this->make($endpoint, $params, $values, $user, $param->name.'='.$label);
                }
            }
        }

        return array_slice($cases, 0, $this->maxPerEndpoint * count($endpoint->users));
    }

    /**
     * @param list<Param>          $params
     * @param array<string, mixed> $values
     * @param string|int|null      $user
     */
    private function make(Endpoint $endpoint, array $params, array $values, $user, string $label): RequestCase
    {
        $uri = $endpoint->uri;
        $query = [];
        $body = [];

        foreach ($params as $param) {
            $value = $values[$param->in.':'.$param->name];

            if ($param->in === Param::IN_PATH) {
                $uri = str_replace(['{'.$param->name.'}', '{'.$param->name.'?}'], rawurlencode((string) $value), $uri);
                continue;
            }

            if ($value === ValueGenerator::MISSING) {
                continue;
            }

            if ($param->in === Param::IN_BODY) {
                $body[$param->name] = $value;
            } else {
                $query[$param->name] = $value;
            }
        }

        // Optional path parameters that were not discovered: /posts/{page?}
        $uri = (string) preg_replace('/\/?\{[^}]+\?\}/', '', $uri);

        $id = substr(sha1($endpoint->name().'|'.json_encode($user).'|'.$label), 0, 12);

        return new RequestCase($id, $endpoint->method, $uri, $query, $body, [], $user, null, $label, $endpoint->name());
    }
}
