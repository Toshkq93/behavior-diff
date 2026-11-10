<?php

namespace Toshkq93\BehaviorDiff\Discovery;

/**
 * Finds the endpoints of an application.
 */
interface Discovery
{
    /**
     * @return list<Endpoint>
     */
    public function discover(): array;
}
