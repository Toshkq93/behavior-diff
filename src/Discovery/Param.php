<?php

namespace Toshkq93\BehaviorDiff\Discovery;

/**
 * A request parameter an endpoint reads.
 */
final class Param
{
    const IN_PATH = 'path';
    const IN_QUERY = 'query';
    const IN_BODY = 'body';

    const TYPE_STRING = 'string';
    const TYPE_INT = 'int';
    const TYPE_FLOAT = 'float';
    const TYPE_BOOL = 'bool';
    const TYPE_EMAIL = 'email';
    const TYPE_DATE = 'date';
    const TYPE_ARRAY = 'array';

    /** @var string */
    public $name;

    /** @var string */
    public $in;

    /** @var string */
    public $type;

    /** @var bool */
    public $required;

    /** @var list<mixed> Known valid values (existing ids, enum values); the first one is used by the base case */
    public $values;

    /** @var int|null */
    public $maxLength;

    /**
     * @param list<mixed> $values
     */
    public function __construct(
        string $name,
        string $in = self::IN_QUERY,
        string $type = self::TYPE_STRING,
        bool $required = false,
        array $values = [],
        ?int $maxLength = null
    ) {
        $this->name = $name;
        $this->in = $in;
        $this->type = $type;
        $this->required = $required;
        $this->values = $values;
        $this->maxLength = $maxLength;
    }

    /**
     * Guesses the type from the parameter name when nothing better is known.
     */
    public static function guessType(string $name): string
    {
        $name = strtolower($name);

        if ($name === 'id' || preg_match('/(^|_)(id|page|limit|offset|count|qty|quantity|year|month|day|age)$/', $name)) {
            return self::TYPE_INT;
        }

        if (preg_match('/(^|_)(price|amount|total|sum|rate|lat|lng|latitude|longitude)$/', $name)) {
            return self::TYPE_FLOAT;
        }

        if (strpos($name, 'email') !== false) {
            return self::TYPE_EMAIL;
        }

        if (preg_match('/(^|_)(date|from|to|since|until)$|_at$|_on$/', $name)) {
            return self::TYPE_DATE;
        }

        if (preg_match('/^(is|has|can|show|enable|enabled|active|remember)(_|$)/', $name)) {
            return self::TYPE_BOOL;
        }

        return self::TYPE_STRING;
    }
}
