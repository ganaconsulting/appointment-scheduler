<?php

namespace Gana\Scheduler\RingCentral;

/**
 * Creates RingCentral Video meetings ("bridges") for the user the JWT belongs to.
 *
 * The RingCentral app needs the "Video" permission. RingCentral's guide:
 * https://developers.ringcentral.com/guide/video/api/create-meetings
 * (RingCentral marks the Video API as beta.)
 */
final class VideoMeetings
{
    public const TYPE_SCHEDULED = 'Scheduled'; // kept until it goes unused for a long time
    public const TYPE_INSTANT   = 'Instant';   // deleted by RingCentral after three days

    public function __construct(private readonly RingCentralClient $client)
    {
    }

    /**
     * Create a meeting and return its join link.
     *
     * @param string $name        Shown in RingCentral, e.g. "Appointment with Maria (Dec 15, 10:00 AM)"
     * @param string $type        TYPE_SCHEDULED for a booked appointment
     * @param array  $security    RingCentral's `security` options, e.g. ['passwordProtected' => true]
     * @param array  $preferences RingCentral's `preferences` options, e.g. ['joinBeforeHost' => false]
     */
    public function create(
        string $name,
        string $type = self::TYPE_SCHEDULED,
        array $security = [],
        array $preferences = [],
    ): Meeting {
        $body = ['name' => $name, 'type' => $type];
        if ($security !== []) {
            $body['security'] = $security;
        }
        if ($preferences !== []) {
            $body['preferences'] = $preferences;
        }

        $data = $this->client->request('POST', '/rcvideo/v2/account/~/extension/~/bridges', $body);

        $joinUrl = $data['discovery']['web'] ?? null;
        if (!is_string($joinUrl) || $joinUrl === '') {
            throw new RingCentralException(
                'RingCentral created the meeting but sent no join link.',
                200,
                json_encode($data) ?: '',
            );
        }

        return new Meeting(
            $joinUrl,
            isset($data['id']) ? (string) $data['id'] : null,
            (string) ($data['name'] ?? $name),
            $data,
        );
    }
}
