<?php
/*
 * Books one appointment the way a confirmation email needs it:
 *   1. creates a RingCentral Video meeting,
 *   2. writes the calendar invite (examples/output/invite.ics),
 *   3. prints the "Add to Google Calendar" link.
 *
 * Run from the project folder:  php examples/book-appointment.php
 * Without config.php it skips RingCentral and uses a sample link, so the
 * calendar parts can be tried without a RingCentral account.
 */
require __DIR__ . '/../autoload.php';

use Gana\Scheduler\Calendar\Event;
use Gana\Scheduler\Calendar\GoogleCalendarLink;
use Gana\Scheduler\Calendar\IcsInvite;
use Gana\Scheduler\RingCentral\RingCentralClient;
use Gana\Scheduler\RingCentral\RingCentralException;
use Gana\Scheduler\RingCentral\VideoMeetings;

// The appointment: Monday at 10:00 AM in Puerto Rico, 30 minutes
$start    = new DateTimeImmutable('next monday 10:00', new DateTimeZone('America/Puerto_Rico'));
$duration = 30;
$guest    = ['name' => 'Maria Rivera', 'email' => 'maria@example.com'];
$host     = ['name' => 'GANA Consulting', 'email' => 'info@example.com'];

// 1. The video meeting
$configFile = __DIR__ . '/../config.php';
if (is_file($configFile)) {
    $rc     = (require $configFile)['ringcentral'];
    $client = new RingCentralClient($rc['client_id'], $rc['client_secret'], $rc['jwt'], $rc['server']);
    try {
        $meeting = (new VideoMeetings($client))->create(
            'Appointment with ' . $guest['name'] . ' (' . $start->format('M j, g:i A T') . ')'
        );
    } catch (RingCentralException $e) {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
    $joinUrl = $meeting->joinUrl;
    echo "RingCentral meeting created: {$joinUrl}" . PHP_EOL;
} else {
    $joinUrl = 'https://v.ringcentral.com/join/000000000';
    echo "No config.php: using a sample meeting link ({$joinUrl})" . PHP_EOL;
}

// 2. The calendar invite, as an invitation the guest can accept
$event = new Event(
    start: $start,
    durationMinutes: $duration,
    title: 'Meeting with ' . $host['name'],
    description: "Join the video call: {$joinUrl}",
    location: $joinUrl,
    organizerEmail: $host['email'],
    organizerName: $host['name'],
    attendeeEmail: $guest['email'],
    attendeeName: $guest['name'],
);

$outDir = __DIR__ . '/output';
if (!is_dir($outDir)) {
    mkdir($outDir, 0775, true);
}
file_put_contents($outDir . '/invite.ics', (new IcsInvite())->render($event));
echo 'Calendar invite written: examples/output/invite.ics' . PHP_EOL;

// 3. The Google Calendar link
echo 'Add to Google Calendar: ' . (new GoogleCalendarLink())->url($event) . PHP_EOL;
