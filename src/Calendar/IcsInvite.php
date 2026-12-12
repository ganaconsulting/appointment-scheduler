<?php

namespace Gana\Scheduler\Calendar;

/**
 * Builds an .ics file (iCalendar, RFC 5545) to attach to a confirmation email.
 * Outlook, Apple Calendar and Google Calendar all open it.
 *
 * With an organizer and an attendee it is an invitation (METHOD:REQUEST) the
 * attendee can accept; without them it is a plain event to add (METHOD:PUBLISH).
 */
final class IcsInvite
{
    public function __construct(private readonly string $productId = '-//GANA Consulting//Appointment Scheduler//EN')
    {
    }

    public function render(Event $event): string
    {
        $isInvitation = $event->organizerEmail !== null && $event->attendeeEmail !== null;

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:' . $this->productId,
            'CALSCALE:GREGORIAN',
            'METHOD:' . ($isInvitation ? 'REQUEST' : 'PUBLISH'),
            'BEGIN:VEVENT',
            'UID:' . $event->uid,
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . $event->startUtc()->format('Ymd\THis\Z'),
            'DTEND:' . $event->endUtc()->format('Ymd\THis\Z'),
            'SUMMARY:' . self::text($event->title),
        ];
        if ($event->description !== '') {
            $lines[] = 'DESCRIPTION:' . self::text($event->description);
        }
        if ($event->location !== '') {
            $lines[] = 'LOCATION:' . self::text($event->location);
        }
        if ($isInvitation) {
            $lines[] = 'ORGANIZER' . self::cn($event->organizerName) . ':mailto:' . $event->organizerEmail;
            $lines[] = 'ATTENDEE' . self::cn($event->attendeeName) . ';ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:' . $event->attendeeEmail;
        }
        $lines[] = 'STATUS:CONFIRMED';
        $lines[] = 'SEQUENCE:0';
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    /** Escape a text value: backslash, semicolon, comma and line breaks (RFC 5545 §3.3.11). */
    private static function text(string $value): string
    {
        $value = str_replace(["\\", ';', ','], ["\\\\", '\\;', '\\,'], $value);
        return str_replace(["\r\n", "\r", "\n"], '\\n', $value);
    }

    private static function cn(string $name): string
    {
        $name = trim(str_replace(['"', "\r", "\n"], '', $name));
        return $name === '' ? '' : ';CN="' . $name . '"';
    }

    /** Lines longer than 75 bytes continue on the next line after a space (RFC 5545 §3.1), never splitting a character. */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out   = '';
        $chunk = '';
        $limit = 75;
        foreach (mb_str_split($line) as $char) {
            if (strlen($chunk) + strlen($char) > $limit) {
                $out  .= $chunk . "\r\n ";
                $chunk = '';
                $limit = 74; // continuation lines start with the space
            }
            $chunk .= $char;
        }
        return $out . $chunk;
    }
}
