<?php

use App\Models\Attraction;
use App\Models\User;
use Database\Seeders\AttractionSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(AttractionSeeder::class);
    $this->user = User::factory()->create();
    $this->actingAs($this->user, 'sanctum');

    $this->payload = [
        'name' => 'Trip to toronto',
        'city' => 'toronto',
        'startDate' => '2027-01-10T05:00:00.000Z',
        'endDate' => '2027-01-12T05:00:00.000Z',
    ];
    $this->trip = $this->user->trips()->create([
        'name' => 'Trip to toronto',
        'city' => 'toronto',
        'start_date' => '2027-01-10T05:00:00.000Z',
        'end_date' => '2027-01-12T05:00:00.000Z',
    ]);
    $this->place = ['tripId' => $this->trip->id, 'attractionId' => Attraction::first()->id];
});

it('renames a trip and keeps the rest', function () {
    $this->patchJson("/api/trips/{$this->trip->id}", ['name' => 'Family visit'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Family visit');

    $trip = $this->getJson("/api/trips/{$this->trip->id}")->json('data');
    expect($trip['name'])->toBe('Family visit')
        ->and($trip['city'])->toBe('toronto')
        ->and(Carbon::parse($trip['startDate'])->equalTo('2027-01-10T05:00:00Z'))->toBeTrue()
        ->and(Carbon::parse($trip['endDate'])->equalTo('2027-01-12T05:00:00Z'))->toBeTrue();
});

it('changes the dates of a trip and keeps its places', function () {
    $this->postJson('/api/trip-items', $this->place)->assertCreated();

    $this->patchJson("/api/trips/{$this->trip->id}", [
        'startDate' => '2027-02-01T05:00:00.000Z',
        'endDate' => '2027-02-03T05:00:00.000Z',
    ])->assertOk();

    $trip = $this->getJson("/api/trips/{$this->trip->id}")->json('data');
    expect(Carbon::parse($trip['startDate'])->equalTo('2027-02-01T05:00:00Z'))->toBeTrue()
        ->and(Carbon::parse($trip['endDate'])->equalTo('2027-02-03T05:00:00Z'))->toBeTrue()
        ->and($trip['name'])->toBe('Trip to toronto');
    $this->getJson("/api/trips/{$this->trip->id}/items")->assertJsonCount(1, 'data');
});

it('deletes a trip and its places but no other trip', function () {
    $other = $this->postJson('/api/trips', $this->payload)->json('data.id');
    $this->postJson('/api/trip-items', $this->place)->assertCreated();
    $kept = $this->postJson('/api/trip-items', [...$this->place, 'tripId' => $other])->json('data.id');

    $this->deleteJson("/api/trips/{$this->trip->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $this->trip->id);

    $this->getJson("/api/trips/{$this->trip->id}")->assertNotFound();
    $this->deleteJson("/api/trips/{$this->trip->id}")->assertNotFound();
    $this->getJson('/api/trips')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other);
    $this->assertDatabaseCount('trip_items', 1);
    $this->assertDatabaseHas('trip_items', ['id' => $kept]);
});

it('accepts a trip of one day', function () {
    $day = ['startDate' => '2027-01-10T05:00:00.000Z', 'endDate' => '2027-01-10T05:00:00.000Z'];

    $this->postJson('/api/trips', [...$this->payload, ...$day])->assertCreated();
    $this->patchJson("/api/trips/{$this->trip->id}", $day)->assertOk();
});

it('refuses bad trip details', function (array $details, string $field) {
    $this->postJson('/api/trips', [...$this->payload, ...$details])
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->patchJson("/api/trips/{$this->trip->id}", $details)
        ->assertUnprocessable()->assertJsonValidationErrors($field);

    expect($this->user->trips()->count())->toBe(1)
        ->and($this->trip->fresh()->name)->toBe('Trip to toronto');
})->with([
    'ends before it starts' => [['startDate' => '2027-01-10', 'endDate' => '2027-01-09'], 'endDate'],
    'dates with extra words' => [['startDate' => '2027-01-10 +1 week', 'endDate' => '2027-01-10 +2 weeks'], 'startDate'],
    'a day that does not exist' => [['startDate' => '2027-02-30', 'endDate' => '2027-03-01'], 'startDate'],
    'the year 0' => [['startDate' => '0000-01-01', 'endDate' => '2027-03-01'], 'startDate'],
    'a list as a date' => [['startDate' => ['2027-01-10'], 'endDate' => '2027-01-12'], 'startDate'],
    'an empty name' => [['name' => ''], 'name'],
    'a very long name' => [['name' => str_repeat('a', 256)], 'name'],
    'a list as a name' => [['name' => ['a']], 'name'],
    'an empty city' => [['city' => null], 'city'],
]);

it('refuses a change that would do nothing or half of it', function (array $details) {
    $this->patchJson("/api/trips/{$this->trip->id}", $details)->assertUnprocessable();
})->with([
    'nothing' => [[]],
    'an unknown field' => [['title' => 'Family visit']],
    'only a start' => [['startDate' => '2027-02-01']],
    'only an end' => [['endDate' => '2027-02-01']],
]);

it('refuses bad places', function (array $details, string $field) {
    $this->postJson('/api/trip-items', [...$this->place, ...$details])
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'times with extra words' => [['start' => '2027-01-10 +1 week', 'end' => '2027-01-10 +2 weeks'], 'start'],
    'the year 0' => [['start' => '0000-01-01', 'end' => '2027-01-10'], 'start'],
    'a trip that is a word' => [['tripId' => 'abc'], 'tripId'],
    'a list of trips' => [['tripId' => [1]], 'tripId'],
    'a huge attraction number' => [['attractionId' => '99999999999999999999'], 'attractionId'],
]);

it('answers "not found" for ids that cannot exist', function (string $id) {
    foreach (["/api/trips/{$id}", "/api/trips/{$id}/items", "/api/trip-items/trip/{$id}", "/api/schedule-items/trip/{$id}"] as $path) {
        $this->getJson($path)->assertNotFound();
    }
    $this->patchJson("/api/trips/{$id}", ['name' => 'Family visit'])->assertNotFound();
    $this->patchJson("/api/trip-items/{$id}", ['start' => null, 'end' => null])->assertNotFound();
    foreach (['trips', 'trip-items', 'schedule-items'] as $type) {
        $this->deleteJson("/api/{$type}/{$id}")->assertNotFound();
    }
})->with(['abc', '999999', '99999999999999999999']);

it('does not claim success for things it cannot do', function (string $method, string $path) {
    $status = $this->json($method, $path)->status();

    expect($status)->toBeIn([404, 405]);
})->with([
    ['POST', '/api/attractions'],
    ['GET', '/api/attractions/1'],
    ['PATCH', '/api/attractions/1'],
    ['DELETE', '/api/attractions/1'],
    ['GET', '/api/trip-items'],
    ['GET', '/api/trip-items/1'],
]);
