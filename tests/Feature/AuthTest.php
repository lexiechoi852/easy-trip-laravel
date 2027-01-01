<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

function attemptLogin(string $email, string $password, string $forwardedFor = '203.0.113.1')
{
    return test()->postJson(
        '/api/login',
        ['email' => $email, 'password' => $password],
        ['X-Forwarded-For' => $forwardedFor],
    );
}

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'sam@example.test']);
});

it('requires at least 8 characters for a new password', function () {
    $signup = fn (string $password) => $this->postJson('/api/signup', [
        'name' => 'Kim',
        'email' => 'kim@example.test',
        'password' => $password,
    ]);

    $signup('1234567')->assertUnprocessable()->assertJsonValidationErrors('password');
    $signup('12345678')->assertCreated();
});

it('blocks login after 5 wrong passwords, even with the right one', function () {
    foreach (range(1, 5) as $_) {
        attemptLogin('sam@example.test', 'wrong')->assertUnprocessable();
    }

    attemptLogin('sam@example.test', 'password')->assertTooManyRequests();
    attemptLogin('SAM@example.test', 'password')->assertTooManyRequests();

    $this->travel(61)->seconds();
    attemptLogin('sam@example.test', 'password')->assertOk();
});

it('counts wrong passwords across copies of the API', function () {
    foreach (range(1, 5) as $_) {
        attemptLogin('sam@example.test', 'wrong');
        Cache::store('array')->flush();
        Cache::store('file')->flush();
    }

    attemptLogin('sam@example.test', 'password')->assertTooManyRequests();
});

it('logs out one device without ending the others', function () {
    $phone = attemptLogin('sam@example.test', 'password')->json('accessToken');
    $laptop = attemptLogin('sam@example.test', 'password')->json('accessToken');

    $this->withToken($phone)->postJson('/api/logout')->assertOk();

    Auth::forgetGuards();
    $this->withToken($phone)->getJson('/api/user')->assertUnauthorized();
    Auth::forgetGuards();
    $this->withToken($laptop)->getJson('/api/user')->assertOk();
});

it('does not lock out visitors at other addresses', function () {
    foreach (range(1, 6) as $_) {
        attemptLogin('sam@example.test', 'wrong', '203.0.113.1');
    }

    attemptLogin('sam@example.test', 'password', '198.51.100.7')->assertOk();
});

it('cannot be bypassed by forging the forwarded address', function () {
    foreach (range(1, 5) as $i) {
        attemptLogin('sam@example.test', 'wrong', "10.0.0.{$i}, 203.0.113.1")->assertUnprocessable();
    }

    attemptLogin('sam@example.test', 'wrong', '10.0.0.99, 203.0.113.1')->assertTooManyRequests();
});

it('forgets wrong passwords after a successful login', function () {
    foreach (range(1, 4) as $_) {
        attemptLogin('sam@example.test', 'wrong');
    }
    attemptLogin('sam@example.test', 'password')->assertOk();

    attemptLogin('sam@example.test', 'wrong')->assertUnprocessable();
    attemptLogin('sam@example.test', 'password')->assertOk();
});

it('expires login tokens after 7 days', function () {
    $token = attemptLogin('sam@example.test', 'password')->json('accessToken');

    $this->travel(6)->days();
    $this->withToken($token)->getJson('/api/user')->assertOk();

    $this->app['auth']->forgetGuards();
    $this->travel(2)->days();
    $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
});

it('signs up, logs in and logs out', function () {
    $details = ['email' => 'kim@example.test', 'password' => 'long-enough'];

    $this->postJson('/api/signup', [...$details, 'name' => 'Kim'])
        ->assertCreated()
        ->assertJsonPath('data.email', 'kim@example.test')
        ->assertJsonMissingPath('data.password');

    $token = $this->postJson('/api/login', $details)
        ->assertOk()
        ->assertJsonPath('user.name', 'Kim')
        ->json('accessToken');

    $this->withToken($token)->getJson('/api/user')->assertOk()->assertJsonMissingPath('password');
    $this->withToken($token)->postJson('/api/logout')->assertOk();

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
});

it('refuses a second account with the same email', function () {
    $this->postJson('/api/signup', [
        'name' => 'Sam again',
        'email' => 'sam@example.test',
        'password' => 'long-enough',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});

describe('through the website', function () {
    beforeEach(fn () => config(['services.website.secret' => 'shared-secret']));

    $attempt = fn (string $password, string $visitor, string $secret = 'shared-secret') => test()->postJson(
        '/api/login',
        ['email' => 'sam@example.test', 'password' => $password],
        ['X-Forwarded-For' => '192.0.2.50', 'X-Visitor-Ip' => $visitor, 'X-Website-Secret' => $secret],
    );

    it('counts wrong passwords for each visitor', function () use ($attempt) {
        foreach (range(1, 5) as $_) {
            $attempt('wrong', '203.0.113.1')->assertUnprocessable();
        }

        $attempt('password', '203.0.113.1')->assertTooManyRequests();
        $attempt('password', '198.51.100.7')->assertOk();
    });

    it('ignores visitor addresses sent without the right secret', function (?string $configured, string $sent) use ($attempt) {
        config(['services.website.secret' => $configured]);

        foreach (range(1, 5) as $i) {
            $attempt('wrong', "203.0.113.{$i}", $sent)->assertUnprocessable();
        }

        $attempt('password', '203.0.113.99', $sent)->assertTooManyRequests();
    })->with([
        'wrong secret' => ['shared-secret', 'guess'],
        'no secret sent' => ['shared-secret', ''],
        'no secret set up' => [null, ''],
    ]);

    it('ignores a visitor address that is not an address', function () use ($attempt) {
        foreach (range(1, 5) as $i) {
            $attempt('wrong', "not-an-address-{$i}")->assertUnprocessable();
        }

        $attempt('password', 'not-an-address-6')->assertTooManyRequests();
    });
});
