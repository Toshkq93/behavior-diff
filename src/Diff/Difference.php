<?php

namespace Toshkq93\BehaviorDiff\Diff;

/**
 * One way in which the new version behaved differently for a case.
 */
final class Difference
{
    const CRITICAL = 4; // the new version crashes or does not respond
    const HIGH = 3;     // different status, data written, mail sent, ...
    const MEDIUM = 2;   // different response body or headers, new warnings
    const LOW = 1;      // new deprecations

    const NAMES = [self::CRITICAL => 'critical', self::HIGH => 'high', self::MEDIUM => 'medium', self::LOW => 'low'];

    /** @var int */
    public $severity;

    /** @var string status, header, body, error, effect, missing */
    public $kind;

    /** @var string */
    public $title;

    /** @var string old / new excerpt */
    public $details;

    public function __construct(int $severity, string $kind, string $title, string $details = '')
    {
        $this->severity = $severity;
        $this->kind = $kind;
        $this->title = $title;
        $this->details = $details;
    }

    public function severityName(): string
    {
        return self::NAMES[$this->severity];
    }
}
