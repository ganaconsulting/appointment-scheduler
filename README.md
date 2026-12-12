# Appointment Scheduler for PHP

Building blocks for booking appointments in PHP, starting with the part every confirmation email needs:

- **RingCentral Video meetings**: sign in with a JWT credential and create a meeting for each appointment.
- **Calendar invites**: an `.ics` file that Outlook, Apple Calendar and Google Calendar open, as an invitation the guest can accept.
- **"Add to Google Calendar" links**.

This code comes from the scheduler behind [ganaconsulting.com/appointment](https://ganaconsulting.com/appointment/),
where every booking gets its own RingCentral Video meeting, a calendar invite and a Google Calendar link.

No dependencies beyond PHP 8.1+ with the `curl` and `json` extensions.

## Install

With Composer, straight from GitHub:

```bash
composer config repositories.appointment-scheduler vcs https://github.com/ganaconsulting/appointment-scheduler
composer require ganaconsulting/appointment-scheduler:dev-main
```

Without Composer, copy the folder into your project and load it once:

```php
require 'appointment-scheduler/autoload.php';
```

## Set up RingCentral (once)

1. In the [RingCentral Developer Console](https://developers.ringcentral.com/), create an app with
   **JWT auth flow** and the **Video** permission.
2. Create a **JWT credential** for the user who will host the meetings (Developer Console → Credentials).
3. Keep the app's **client ID**, **client secret** and the **JWT** in your config, never in code you publish.

## Book an appointment

```php
use Gana\Scheduler\RingCentral\RingCentralClient;
use Gana\Scheduler\RingCentral\VideoMeetings;
use Gana\Scheduler\Calendar\Event;
use Gana\Scheduler\Calendar\IcsInvite;
use Gana\Scheduler\Calendar\GoogleCalendarLink;

// 1. A RingCentral Video meeting
$client  = new RingCentralClient($clientId, $clientSecret, $jwt);
$meeting = (new VideoMeetings($client))->create('Appointment with Maria Rivera (Dec 15, 10:00 AM AST)');
$meeting->joinUrl;   // https://v.ringcentral.com/join/123456789

// 2. The calendar invite (attach it to the confirmation email as invite.ics)
$start = new DateTimeImmutable('2026-12-15 10:00', new DateTimeZone('America/Puerto_Rico'));
$event = new Event(
    start: $start,
    durationMinutes: 30,
    title: 'Meeting with GANA Consulting',
    description: "Join the video call: {$meeting->joinUrl}",
    location: $meeting->joinUrl,
    organizerEmail: 'info@example.com',
    organizerName: 'GANA Consulting',
    attendeeEmail: 'maria@example.com',
    attendeeName: 'Maria Rivera',
);
$ics = (new IcsInvite())->render($event);

// 3. The "Add to Google Calendar" link for the email
$googleUrl = (new GoogleCalendarLink())->url($event);
```

A runnable version is in [`examples/book-appointment.php`](examples/book-appointment.php). Copy
`config.sample.php` to `config.php` with your RingCentral keys and run `php examples/book-appointment.php`.
Without `config.php` it uses a sample meeting link, so you can try the calendar parts without a RingCentral account.

## What each piece does

| Class | What it does |
|---|---|
| `RingCentral\RingCentralClient` | Signs in with the JWT (`/restapi/oauth/token`), keeps the access token until a minute before it expires, and sends API requests. One client can create many meetings with one sign-in. |
| `RingCentral\VideoMeetings` | `create($name, $type, $security, $preferences)`: creates a meeting ("bridge") and returns a `Meeting` with `joinUrl`, `id` and RingCentral's full answer (`raw`). `$security` and `$preferences` are passed to RingCentral as given (for example `['passwordProtected' => true]`). |
| `Calendar\Event` | One appointment: start (any time zone), length, title, description, location, and optionally the organizer and the guest. `Event::forMeeting()` is a shortcut for a video call. |
| `Calendar\IcsInvite` | The `.ics` file, following RFC 5545. Times are sent as UTC, so every calendar shows the reader's own time; text is escaped and long lines folded. With an organizer and a guest it's an invitation (`METHOD:REQUEST`); without them, a plain event (`METHOD:PUBLISH`). |
| `Calendar\GoogleCalendarLink` | The "Add to Google Calendar" link for the same event. |

## When something goes wrong

Every error is a `Gana\Scheduler\SchedulerException`. RingCentral refusals are a `RingCentralException` carrying
RingCentral's own message, the HTTP status (`httpStatus`) and the full answer (`responseBody`) for your logs:

```php
try {
    $meeting = $meetings->create('Appointment with Maria Rivera');
} catch (RingCentralException $e) {
    error_log($e->getMessage());   // RingCentral refused POST …/bridges: … needs to have [Video] permission
}
```

The library never hands back a made-up link. If RingCentral doesn't return a join link, `create()` throws, so a guest
never receives a link that opens nothing.

RingCentral marks its Video API as beta; see RingCentral's guide,
[Scheduling and creating a meeting bridge](https://developers.ringcentral.com/guide/video/api/create-meetings).

## Tests

```bash
php tests/run.php
```

The tests use a fake RingCentral, so they need no account and send nothing over the network.

## Where this is going

This first release is the meeting and calendar part. The rest of the scheduler behind ganaconsulting.com/appointment
will follow as more building blocks in the same library:

- **Availability**: open hours, blocked time, and free slots shown in the visitor's time zone (bookings stored in UTC).
- **Bookings**: booking and cancelling, with a cancel link for the guest.
- **Booking from other websites**: one scheduler, several sites, each with its own key.
- **Emails**: confirmation, reminder and cancellation emails with the invite attached.

## Need help?

**GANA Consulting** builds and supports integrations, APIs, connections to older systems, and new features for apps
that already exist. Write to info@ganaconsulting.com or visit [ganaconsulting.com](https://ganaconsulting.com).

*RingCentral is a trademark of RingCentral, Inc. This library is independent and not affiliated with RingCentral.*
