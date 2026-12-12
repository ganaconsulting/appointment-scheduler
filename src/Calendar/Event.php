<?php

namespace Gana\Scheduler\Calendar;

use DateTimeImmutable;
use DateTimeZone;
use Gana\Scheduler\SchedulerException;

/**
 * One appointment, as calendars need it. The start keeps its own time zone;
 * invites and links always send it as UTC, so every calendar shows it in the
 * reader's own zone.
 */
final class Event
{
    public readonly string $uid;

    /**
     * @param string      $uid A stable ID, so a later update or cancel replaces this event. Made up when empty.
     */
    public function __construct(
        public readonly DateTimeImmutable $start,
        public readonly int $durationMinutes,
        public readonly string $title,
        public readonly string $description = '',
        public readonly string $location = '',
        public readonly ?string $organizerEmail = null,
        public readonly string $organizerName = '',
        public readonly ?string $attendeeEmail = null,
        public readonly string $attendeeName = '',
        string $uid = '',
    ) {
        if ($durationMinutes < 1) {
            throw new SchedulerException('An event lasts at least one minute.');
        }
        if (trim($title) === '') {
            throw new SchedulerException('An event needs a title.');
        }
        $this->uid = $uid !== '' ? $uid : bin2hex(random_bytes(16)) . '@appointment-scheduler';
    }

    /** A video meeting event: the join link goes in the location and the description. */
    public static function forMeeting(
        DateTimeImmutable $start,
        int $durationMinutes,
        string $title,
        string $joinUrl,
        string $intro = 'Join the video call:',
    ): self {
        return new self($start, $durationMinutes, $title, trim($intro . ' ' . $joinUrl), $joinUrl);
    }

    public function startUtc(): DateTimeImmutable
    {
        return $this->start->setTimezone(new DateTimeZone('UTC'));
    }

    public function endUtc(): DateTimeImmutable
    {
        return $this->startUtc()->modify("+{$this->durationMinutes} minutes");
    }
}
