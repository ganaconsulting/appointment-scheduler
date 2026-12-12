<?php

namespace Gana\Scheduler\Http;

/**
 * The one way this library talks to other services. CurlHttpClient is the real
 * one; tests pass a fake so nothing leaves the machine.
 */
interface HttpClient
{
    /**
     * @param array<string,string> $headers Header name => value
     * @param string|null          $body    Raw request body
     */
    public function send(string $method, string $url, array $headers = [], ?string $body = null): HttpResponse;
}
