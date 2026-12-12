<?php
/*
 * Tests with no RingCentral account and no network: a fake HTTP client plays
 * RingCentral and records what was sent.
 *
 * Run from the project folder:  php tests/run.php
 */
require __DIR__ . '/../autoload.php';

use Gana\Scheduler\Calendar\Event;
use Gana\Scheduler\Calendar\GoogleCalendarLink;
use Gana\Scheduler\Calendar\IcsInvite;
use Gana\Scheduler\Http\HttpClient;
use Gana\Scheduler\Http\HttpResponse;
use Gana\Scheduler\RingCentral\RingCentralClient;
use Gana\Scheduler\RingCentral\RingCentralException;
use Gana\Scheduler\RingCentral\VideoMeetings;
use Gana\Scheduler\SchedulerException;

/** Answers each request with the next queued response and records the request. */
final class FakeHttp implements HttpClient
{
    public array $sent = [];

    public function __construct(private array $responses)
    {
    }

    public function send(string $method, string $url, array $headers = [], ?string $body = null): HttpResponse
    {
        $this->sent[] = compact('method', 'url', 'headers', 'body');
        [$status, $data] = array_shift($this->responses);
        return new HttpResponse($status, is_string($data) ? $data : json_encode($data));
    }
}

$failures = 0;
$count    = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $failures, $count;
    $count++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . ($ok || $detail === '' ? '' : " — {$detail}") . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
}
function throws(callable $fn, string $class): ?Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class ? $e : null;
    }
    return null;
}

$token   = [200, ['access_token' => 'TOKEN-1', 'token_type' => 'bearer', 'expires_in' => 3600]];
$meeting = [200, ['id' => '12345', 'name' => 'Appointment with Maria', 'discovery' => ['web' => 'https://v.ringcentral.com/join/123456789']]];

echo 'RingCentral' . PHP_EOL;

$http   = new FakeHttp([$token, $meeting, $meeting]);
$client = new RingCentralClient('CID', 'SECRET', 'JWT-VALUE', RingCentralClient::PRODUCTION, $http);
$video  = new VideoMeetings($client);
$m      = $video->create('Appointment with Maria', VideoMeetings::TYPE_SCHEDULED, ['passwordProtected' => true]);

check('meeting returns the join link', $m->joinUrl === 'https://v.ringcentral.com/join/123456789');
check('meeting keeps RingCentral\'s id', $m->id === '12345');
check('sign-in goes to the token URL', $http->sent[0]['url'] === 'https://platform.ringcentral.com/restapi/oauth/token');
check('sign-in sends client ID and secret as Basic auth', $http->sent[0]['headers']['Authorization'] === 'Basic ' . base64_encode('CID:SECRET'));
parse_str($http->sent[0]['body'], $form);
check('sign-in uses the JWT grant', ($form['grant_type'] ?? '') === 'urn:ietf:params:oauth:grant-type:jwt-bearer' && ($form['assertion'] ?? '') === 'JWT-VALUE');
check('meeting is created on the bridges endpoint', $http->sent[1]['method'] === 'POST'
    && $http->sent[1]['url'] === 'https://platform.ringcentral.com/rcvideo/v2/account/~/extension/~/bridges');
check('meeting request carries the token', $http->sent[1]['headers']['Authorization'] === 'Bearer TOKEN-1');
$sentBody = json_decode($http->sent[1]['body'], true);
check('meeting request sends name, type and security', $sentBody === [
    'name' => 'Appointment with Maria', 'type' => 'Scheduled', 'security' => ['passwordProtected' => true],
]);

$video->create('Second appointment');
check('a second meeting reuses the token (no second sign-in)', count($http->sent) === 3
    && $http->sent[2]['headers']['Authorization'] === 'Bearer TOKEN-1');
check('options left empty are not sent', !array_key_exists('security', json_decode($http->sent[2]['body'], true)));

$e = throws(fn () => (new VideoMeetings(new RingCentralClient('CID', 'BAD', 'JWT', RingCentralClient::PRODUCTION,
    new FakeHttp([[400, ['error' => 'invalid_client', 'error_description' => 'Invalid client: CID']]]))))->create('x'),
    RingCentralException::class);
check('a refused sign-in throws with RingCentral\'s message', $e !== null
    && str_contains($e->getMessage(), 'Invalid client: CID') && $e->httpStatus === 400);

$e = throws(fn () => (new VideoMeetings(new RingCentralClient('CID', 'SECRET', 'JWT', RingCentralClient::PRODUCTION,
    new FakeHttp([$token, [403, ['errors' => [['errorCode' => 'CMN-408', 'message' => 'In order to call this API endpoint, application needs to have [Video] permission']]]]]))))->create('x'),
    RingCentralException::class);
check('a refused meeting throws with RingCentral\'s message', $e !== null
    && str_contains($e->getMessage(), '[Video] permission') && $e->httpStatus === 403);

$e = throws(fn () => (new VideoMeetings(new RingCentralClient('CID', 'SECRET', 'JWT', RingCentralClient::PRODUCTION,
    new FakeHttp([$token, [200, ['id' => '1']]]))))->create('x'), RingCentralException::class);
check('a meeting with no join link throws instead of returning a dead link', $e !== null);

check('missing keys are refused up front', throws(fn () => new RingCentralClient('', 'S', 'J'), RingCentralException::class) !== null);

echo PHP_EOL . 'Calendar' . PHP_EOL;

$start = new DateTimeImmutable('2026-12-15 10:00', new DateTimeZone('America/Puerto_Rico')); // 14:00 UTC
$event = new Event(
    start: $start,
    durationMinutes: 30,
    title: 'Meeting with GANA Consulting',
    description: "Join the video call: https://v.ringcentral.com/join/123456789\nBring your questions; we'll take notes, too.",
    location: 'https://v.ringcentral.com/join/123456789',
    organizerEmail: 'info@example.com',
    organizerName: 'GANA Consulting',
    attendeeEmail: 'maria@example.com',
    attendeeName: 'María Rivera',
    uid: 'test-uid@example.com',
);
$ics = (new IcsInvite())->render($event);
$unfolded = str_replace("\r\n ", '', $ics);

check('times are sent as UTC', str_contains($ics, "DTSTART:20261215T140000Z\r\n") && str_contains($ics, "DTEND:20261215T143000Z\r\n"));
check('lines end in CRLF', substr_count($ics, "\r\n") === substr_count($ics, "\n"));
check('no line is longer than 75 bytes', max(array_map('strlen', explode("\r\n", $ics))) <= 75);
check('text is escaped (comma, semicolon, line break)', str_contains($unfolded,
    'DESCRIPTION:Join the video call: https://v.ringcentral.com/join/123456789\\nBring your questions\\; we\'ll take notes\\, too.'));
check('with organizer and attendee it is an invitation', str_contains($ics, 'METHOD:REQUEST')
    && str_contains($unfolded, 'ORGANIZER;CN="GANA Consulting":mailto:info@example.com')
    && str_contains($unfolded, 'ATTENDEE;CN="María Rivera";ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:maria@example.com'));
check('a long line with accents folds without splitting a character', mb_check_encoding($ics, 'UTF-8')
    && str_contains($unfolded, 'María Rivera'));
check('the uid is kept', str_contains($ics, 'UID:test-uid@example.com'));

$plain = (new IcsInvite())->render(Event::forMeeting($start, 30, 'Meeting', 'https://v.ringcentral.com/join/1'));
check('without organizer it is a plain event (PUBLISH) with no ORGANIZER', str_contains($plain, 'METHOD:PUBLISH')
    && !str_contains($plain, 'ORGANIZER') && str_contains($plain, 'LOCATION:https://v.ringcentral.com/join/1'));

$url = (new GoogleCalendarLink())->url($event);
parse_str(parse_url($url, PHP_URL_QUERY), $q);
check('Google link opens Google Calendar\'s event form', str_starts_with($url, 'https://calendar.google.com/calendar/render?action=TEMPLATE'));
check('Google link carries title, UTC dates, details and location', $q['text'] === 'Meeting with GANA Consulting'
    && $q['dates'] === '20261215T140000Z/20261215T143000Z'
    && str_contains($q['details'], 'v.ringcentral.com/join/123456789')
    && $q['location'] === 'https://v.ringcentral.com/join/123456789');

check('an event of 0 minutes is refused', throws(fn () => new Event($start, 0, 'x'), SchedulerException::class) !== null);
check('an event with no title is refused', throws(fn () => new Event($start, 30, '  '), SchedulerException::class) !== null);

echo PHP_EOL . ($failures === 0 ? "All {$count} checks passed." : "{$failures} of {$count} checks failed.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
