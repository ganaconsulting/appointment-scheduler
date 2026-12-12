<?php

namespace Gana\Scheduler\Calendar;

/** An "Add to Google Calendar" link that opens the event, filled in, in the reader's Google Calendar. */
final class GoogleCalendarLink
{
    public function url(Event $event): string
    {
        $query = [
            'action' => 'TEMPLATE',
            'text'   => $event->title,
            'dates'  => $event->startUtc()->format('Ymd\THis\Z') . '/' . $event->endUtc()->format('Ymd\THis\Z'),
        ];
        if ($event->description !== '') {
            $query['details'] = $event->description;
        }
        if ($event->location !== '') {
            $query['location'] = $event->location;
        }
        return 'https://calendar.google.com/calendar/render?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
