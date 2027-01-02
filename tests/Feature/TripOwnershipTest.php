<?php

use App\Models\Attraction;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->intruder = User::factory()->create();

    $this->attraction = Attraction::create([
        'name' => 'CN Tower',
        'description' => 'A tower',
        'latitude' => 43.64,
        'longitude' => -79.38,
        'place_id' => 'place',
        'address' => '290 Bremner Blvd',
        'city' => 'Toronto',
        'postal_code' => 'M5V3L9',
        'image' => 'https://example.test/cn.jpg',
    ]);

    $this->trip = Trip::create([
        'name' => 'Owner trip',
        'city' => 'toronto',
        'start_date' => '2027-01-10',
        'end_date' => '2027-01-12',
        'user_id' => $this->owner->id,
    ]);

    $this->tripItem = TripItem::create([
        'overlap' => false,
        'start' => '2027-01-10 15:00:00',
        'end' => '2027-01-10 17:00:00',
        'attraction_id' => $this->attraction->id,
        'trip_id' => $this->trip->id,
    ]);

    $this->savedItem = TripItem::create([
        'attraction_id' => $this->attraction->id,
        'trip_id' => $this->trip->id,
    ]);

    $this->tripPayload = [
        'name' => 'New trip',
        'city' => 'toronto',
        'startDate' => '2027-02-01',
        'endDate' => '2027-02-03',
    ];

    $this->tripItemPayload = fn () => [
        'overlap' => false,
        'start' => '2027-01-11T15:00:00.000Z',
        'end' => '2027-01-11T17:00:00.000Z',
        'attractionId' => $this->attraction->id,
        'tripId' => $this->trip->id,
    ];
});

describe('another user', function () {
    beforeEach(fn () => $this->actingAs($this->intruder, 'sanctum'));

    it('does not see the trip in the trip list', function () {
        $this->getJson('/api/trips')->assertOk()->assertJsonCount(0, 'data');
    });

    it('cannot read the trip or its items', function (string $path) {
        $this->getJson(sprintf($path, $this->trip->id))->assertNotFound();
    })->with([
        '/api/trips/%d',
        '/api/trips/%d/items',
        '/api/trip-items/trip/%d',
        '/api/schedule-items/trip/%d',
    ]);

    it('cannot list trips by the owner id', function () {
        $this->getJson("/api/trips/user/{$this->owner->id}")->assertNotFound();
    });

    it('cannot change or delete the trip', function () {
        $this->patchJson("/api/trips/{$this->trip->id}", ['name' => 'Mine now'])->assertNotFound();
        $this->deleteJson("/api/trips/{$this->trip->id}")->assertNotFound();

        expect($this->trip->fresh()->name)->toBe('Owner trip')
            ->and($this->trip->trip_items()->count())->toBe(2);
    });

    it('cannot create a trip for the owner', function () {
        $this->postJson('/api/trips', [...$this->tripPayload, 'userId' => $this->owner->id])
            ->assertCreated();

        expect($this->owner->trips()->count())->toBe(1)
            ->and($this->intruder->trips()->count())->toBe(1);
    });

    it('cannot add items to the trip', function () {
        $this->postJson('/api/trip-items', ($this->tripItemPayload)())->assertNotFound();
        $this->postJson('/api/schedule-items', [
            'attractionId' => $this->attraction->id,
            'tripId' => $this->trip->id,
        ])->assertNotFound();

        expect($this->trip->trip_items()->count())->toBe(2);
    });

    it('cannot move a trip item', function () {
        $this->patchJson("/api/trip-items/{$this->tripItem->id}", [
            'start' => '2027-01-11 09:00:00',
            'end' => '2027-01-11 10:00:00',
        ])->assertNotFound();

        expect(Carbon::parse($this->tripItem->fresh()->start)->toDateTimeString())->toBe('2027-01-10 15:00:00');
    });

    it('cannot delete items', function () {
        $this->deleteJson("/api/trip-items/{$this->tripItem->id}")->assertNotFound();
        $this->deleteJson("/api/schedule-items/{$this->savedItem->id}")->assertNotFound();

        $this->assertModelExists($this->tripItem);
        $this->assertModelExists($this->savedItem);
    });
});

describe('the owner', function () {
    beforeEach(fn () => $this->actingAs($this->owner, 'sanctum'));

    it('reads their trips and items', function () {
        $this->getJson('/api/trips')->assertOk()->assertJsonPath('data.0.id', $this->trip->id);
        $this->getJson("/api/trips/user/{$this->owner->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/trips/{$this->trip->id}")->assertOk()->assertJsonPath('data.name', 'Owner trip');
        $this->getJson("/api/trip-items/trip/{$this->trip->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/schedule-items/trip/{$this->trip->id}")->assertOk()->assertJsonCount(1, 'data');
    });

    it('creates a trip with or without the old userId field', function () {
        $this->postJson('/api/trips', $this->tripPayload)->assertCreated();
        $this->postJson('/api/trips', [...$this->tripPayload, 'userId' => $this->owner->id])->assertCreated();

        expect($this->owner->trips()->count())->toBe(3);
    });

    it('adds, moves and deletes items', function () {
        $itemId = $this->postJson('/api/trip-items', ($this->tripItemPayload)())
            ->assertCreated()->json('data.id');
        $this->patchJson("/api/trip-items/{$itemId}", [
            'start' => '2027-01-12 09:00:00',
            'end' => '2027-01-12 10:00:00',
        ])->assertOk()->assertJsonPath('data.start', '2027-01-12 09:00:00');
        $this->deleteJson("/api/trip-items/{$itemId}")->assertOk()->assertJsonPath('data.id', $itemId);
        $this->assertDatabaseMissing('trip_items', ['id' => $itemId]);

        $savedId = $this->postJson('/api/schedule-items', [
            'attractionId' => $this->attraction->id,
            'tripId' => $this->trip->id,
        ])->assertCreated()->json('data.id');
        $this->deleteJson("/api/schedule-items/{$savedId}")->assertOk()->assertJsonPath('data.id', $savedId);
        $this->assertDatabaseMissing('trip_items', ['id' => $savedId]);
    });
});

it('refuses visitors who are not logged in', function () {
    $this->getJson('/api/trips')->assertUnauthorized();
    $this->deleteJson("/api/trip-items/{$this->tripItem->id}")->assertUnauthorized();
});
