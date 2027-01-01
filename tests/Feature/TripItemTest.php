<?php

use App\Models\Attraction;
use App\Models\User;
use Database\Seeders\AttractionSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(AttractionSeeder::class);
    $this->user = User::factory()->create();
    $this->actingAs($this->user, 'sanctum');

    $this->trip = $this->user->trips()->create([
        'name' => 'Toronto trip',
        'city' => 'toronto',
        'start_date' => '2027-01-10',
        'end_date' => '2027-01-12',
    ]);
    $this->place = ['tripId' => $this->trip->id, 'attractionId' => Attraction::first()->id];
    $this->times = ['start' => '2027-01-10T15:00:00.000Z', 'end' => '2027-01-10T17:00:00.000Z'];
});

it('saves a place first and schedules it later as the same item', function () {
    $id = $this->postJson('/api/trip-items', $this->place)
        ->assertCreated()
        ->assertJsonPath('data.start', null)
        ->assertJsonPath('data.end', null)
        ->assertJsonPath('data.overlap', false)
        ->json('data.id');

    $this->patchJson("/api/trip-items/{$id}", $this->times)->assertOk();
    $scheduled = $this->getJson("/api/trips/{$this->trip->id}/items")->assertJsonCount(1, 'data');
    expect($scheduled->json('data.0.id'))->toBe($id)
        ->and($scheduled->json('data.0.start'))->toStartWith('2027-01-10');

    $this->patchJson("/api/trip-items/{$id}", ['start' => null, 'end' => null])->assertOk();
    $this->getJson("/api/trips/{$this->trip->id}/items")
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $id)
        ->assertJsonPath('data.0.start', null);
});

it('refuses incomplete or backwards times', function (array $times) {
    $id = $this->postJson('/api/trip-items', [...$this->place, ...$this->times])->json('data.id');

    $this->postJson('/api/trip-items', [...$this->place, ...$times])->assertUnprocessable();
    $this->patchJson("/api/trip-items/{$id}", $times)->assertUnprocessable();
})->with([
    'no end' => [['start' => '2027-01-10T15:00:00Z', 'end' => null]],
    'no start' => [['start' => null, 'end' => '2027-01-10T15:00:00Z']],
    'ends before it starts' => [['start' => '2027-01-10T15:00:00Z', 'end' => '2027-01-10T14:00:00Z']],
    'not a date' => [['start' => 'soon', 'end' => 'later']],
]);

it('does not unschedule a place when the times are left out', function () {
    $id = $this->postJson('/api/trip-items', [...$this->place, ...$this->times])->json('data.id');

    $this->patchJson("/api/trip-items/{$id}", [])->assertUnprocessable();
});

it('refuses an unknown attraction', function (string $path) {
    $this->postJson($path, [...$this->place, 'attractionId' => 999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attractionId');
})->with(['/api/trip-items', '/api/schedule-items']);

it('keeps saved and scheduled places apart for the current website', function () {
    $saved = $this->postJson('/api/schedule-items', $this->place)->assertCreated()->json('data');
    $scheduled = $this->postJson('/api/trip-items', [...$this->place, ...$this->times, 'overlap' => false])
        ->assertCreated()->json('data.id');

    $this->getJson("/api/schedule-items/trip/{$this->trip->id}")
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0', $saved);
    $this->getJson("/api/trip-items/trip/{$this->trip->id}")
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $scheduled);

    $this->deleteJson("/api/schedule-items/{$scheduled}")->assertNotFound();
});

it('moves saved places into trip items and back without losing any', function () {
    $migration = require database_path('migrations/2027_01_01_000000_merge_schedule_items_into_trip_items.php');
    $this->postJson('/api/trip-items', [...$this->place, ...$this->times])->assertCreated();
    $migration->down();

    $ids = Attraction::orderBy('id')->limit(3)->pluck('id');
    foreach ($ids as $id) {
        DB::table('schedule_items')->insert([
            'trip_id' => $this->trip->id,
            'attraction_id' => $id,
            'created_at' => '2026-03-16 10:00:00',
            'updated_at' => '2026-03-16 10:00:00',
        ]);
    }
    $rows = fn (string $table) => DB::table($table)->orderBy('id')->get(['trip_id', 'attraction_id', 'created_at'])->toArray();
    $before = $rows('schedule_items');

    $migration->up();
    $moved = DB::table('trip_items')->whereNull('start')->orderBy('id')->get(['trip_id', 'attraction_id', 'created_at']);
    expect($moved->toArray())->toEqual($before)
        ->and(DB::table('trip_items')->whereNotNull('start')->count())->toBe(1);

    $migration->down();
    expect($rows('schedule_items'))->toEqual($before)
        ->and(DB::table('trip_items')->count())->toBe(1);
});
