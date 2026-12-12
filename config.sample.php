<?php
/*
 * Copy to config.php (git ignores it) and fill in your RingCentral app's keys.
 * RingCentral Developer Console → your app → Credentials. The app needs the
 * "Video" permission; the JWT belongs to the user who will host the meetings.
 */
return [
    'ringcentral' => [
        'client_id'     => '',
        'client_secret' => '',
        'jwt'           => '',
        'server'        => 'https://platform.ringcentral.com',
    ],
];
