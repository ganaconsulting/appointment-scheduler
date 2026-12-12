<?php

namespace Gana\Scheduler\RingCentral;

use Gana\Scheduler\Http\CurlHttpClient;
use Gana\Scheduler\Http\HttpClient;

/**
 * Signs in to RingCentral with a JWT credential and sends API requests.
 *
 * The access token is kept for the life of this object and fetched again a
 * minute before it expires, so one client can create many meetings with one
 * sign-in. RingCentral: https://developers.ringcentral.com/guide/authentication/jwt-flow
 */
final class RingCentralClient
{
    public const PRODUCTION = 'https://platform.ringcentral.com';

    private ?string $accessToken = null;
    private int $tokenExpiresAt = 0;
    private readonly HttpClient $http;

    /**
     * @param string $clientId     The app's client ID (RingCentral Developer Console)
     * @param string $clientSecret The app's client secret
     * @param string $jwt          A JWT credential for the user whose meetings these are
     * @param string $server       RingCentral's API address
     */
    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $jwt,
        private readonly string $server = self::PRODUCTION,
        ?HttpClient $http = null,
    ) {
        if ($clientId === '' || $clientSecret === '' || $jwt === '') {
            throw new RingCentralException('RingCentral needs a client ID, a client secret and a JWT.');
        }
        $this->http = $http ?? new CurlHttpClient();
    }

    /** A valid access token, signing in when there is none or it is about to expire. */
    public function accessToken(): string
    {
        if ($this->accessToken !== null && time() < $this->tokenExpiresAt - 60) {
            return $this->accessToken;
        }

        $response = $this->http->send('POST', $this->server . '/restapi/oauth/token', [
            'Authorization' => 'Basic ' . base64_encode($this->clientId . ':' . $this->clientSecret),
            'Content-Type'  => 'application/x-www-form-urlencoded',
            'Accept'        => 'application/json',
        ], http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $this->jwt,
        ]));

        $data = $response->json();
        if (!$response->ok() || empty($data['access_token'])) {
            throw new RingCentralException(
                'RingCentral sign-in failed: ' . self::errorText($data, $response->body),
                $response->status,
                $response->body,
            );
        }

        $this->accessToken    = (string) $data['access_token'];
        $this->tokenExpiresAt = time() + (int) ($data['expires_in'] ?? 3600);
        return $this->accessToken;
    }

    /**
     * Send a JSON request to the RingCentral API and return its JSON answer.
     *
     * @param string     $path e.g. '/rcvideo/v2/account/~/extension/~/bridges'
     * @param array|null $body Sent as JSON
     */
    public function request(string $method, string $path, ?array $body = null): array
    {
        $response = $this->http->send($method, $this->server . $path, [
            'Authorization' => 'Bearer ' . $this->accessToken(),
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ], $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $data = $response->json();
        if (!$response->ok()) {
            throw new RingCentralException(
                "RingCentral refused {$method} {$path}: " . self::errorText($data, $response->body),
                $response->status,
                $response->body,
            );
        }
        return $data ?? [];
    }

    /** RingCentral's own error text, from whichever field this endpoint uses. */
    private static function errorText(?array $data, string $raw): string
    {
        $text = $data['error_description'] ?? $data['message'] ?? $data['errors'][0]['message'] ?? $data['error'] ?? null;
        if (is_string($text) && $text !== '') {
            return $text;
        }
        return $raw === '' ? 'empty response' : mb_substr($raw, 0, 300);
    }
}
