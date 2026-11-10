<?php

namespace Toshkq93\BehaviorDiff\Runner;

/**
 * Minimal cookie storage for one scenario: everything is sent to the same host.
 */
final class CookieJar
{
    /** @var array<string, string> */
    private $cookies = [];

    /**
     * @param list<string> $setCookieHeaders values of the Set-Cookie headers
     */
    public function store(array $setCookieHeaders): void
    {
        foreach ($setCookieHeaders as $header) {
            $parts = explode(';', $header);
            $pair = explode('=', trim(array_shift($parts)), 2);

            if (count($pair) !== 2 || $pair[0] === '') {
                continue;
            }

            $expired = $pair[1] === '' || strtolower($pair[1]) === 'deleted';

            foreach ($parts as $attribute) {
                $attribute = explode('=', trim($attribute), 2);
                $name = strtolower($attribute[0]);
                $value = isset($attribute[1]) ? $attribute[1] : '';

                if ($name === 'max-age' && (int) $value <= 0) {
                    $expired = true;
                }

                if ($name === 'expires' && ($time = strtotime($value)) !== false && $time < time()) {
                    $expired = true;
                }
            }

            if ($expired) {
                unset($this->cookies[$pair[0]]);
            } else {
                $this->cookies[$pair[0]] = $pair[1];
            }
        }
    }

    public function header(): ?string
    {
        if ($this->cookies === []) {
            return null;
        }

        $pairs = [];

        foreach ($this->cookies as $name => $value) {
            $pairs[] = $name.'='.$value;
        }

        return implode('; ', $pairs);
    }
}
