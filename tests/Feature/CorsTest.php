<?php

$preflight = fn (string $origin) => test()->call('OPTIONS', '/api/login', server: [
    'HTTP_ORIGIN' => $origin,
    'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
]);

it('accepts every configured site', function (string $origin) use ($preflight) {
    $preflight($origin)->assertHeader('Access-Control-Allow-Origin', $origin);
})->with(['https://easy-trip.lexiechoi.com', 'http://localhost:3000']);

it('refuses other sites', function () use ($preflight) {
    $preflight('https://evil.example')->assertHeaderMissing('Access-Control-Allow-Origin');
});
