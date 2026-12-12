<?php

namespace Gana\Scheduler\RingCentral;

/** A RingCentral Video meeting ("bridge") as RingCentral returned it. */
final class Meeting
{
    /**
     * @param string      $joinUrl The link guests open to join (RingCentral's `discovery.web`)
     * @param string|null $id      RingCentral's bridge ID, for later calls that read, change or delete it
     * @param array       $raw     RingCentral's full answer, for any field not copied here
     */
    public function __construct(
        public readonly string $joinUrl,
        public readonly ?string $id,
        public readonly string $name,
        public readonly array $raw,
    ) {
    }
}
