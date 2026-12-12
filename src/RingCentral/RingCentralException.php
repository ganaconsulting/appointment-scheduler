<?php

namespace Gana\Scheduler\RingCentral;

use Gana\Scheduler\SchedulerException;

/** RingCentral refused a request. The HTTP status and RingCentral's own answer are kept for logging. */
final class RingCentralException extends SchedulerException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        public readonly string $responseBody = '',
    ) {
        parent::__construct($message);
    }
}
