<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('lists the seeded attractions with their opening hours', function () {
    $this->seed(DatabaseSeeder::class);

    $attractions = $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson('/api/attractions')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->json('data');

    $museum = collect($attractions)->firstWhere('name', 'Royal Ontario Museum');

    expect($museum)
        ->city->toBe('Toronto')
        ->latitude->toBe(43.66771)
        ->and($museum['openingHours'])->toHaveCount(7)
        ->and($museum['openingHours'][0]['openingHour'])->toBeNull()
        ->and($museum['openingHours'][1]['openingHour'])->toEndWith('10:00:00')
        ->and($museum['openingHours'][1]['closingHour'])->toEndWith('17:30:00');
});

it('hides attractions from visitors who are not logged in', function () {
    $this->getJson('/api/attractions')->assertUnauthorized();
});
