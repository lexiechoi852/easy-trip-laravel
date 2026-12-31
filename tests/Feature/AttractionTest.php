<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('lists the seeded attractions with their own details', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $attractions = $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson('/api/attractions')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->json('data');

    $attractions = collect($attractions)->keyBy('name');
    $museum = $attractions['Royal Ontario Museum'];

    expect($museum)
        ->city->toBe('Toronto')
        ->latitude->toBe(43.66771)
        ->and($museum['openingHours'])->toHaveCount(7)
        ->and($museum['openingHours'][0]['openingHour'])->toBeNull()
        ->and($museum['openingHours'][1]['openingHour'])->toEndWith('10:00:00')
        ->and($museum['openingHours'][1]['closingHour'])->toEndWith('17:30:00');

    expect($attractions['Art Gallery of Ontario'])
        ->url->toBe('https://ago.ca')
        ->telephone->toBe('4169796648')
        ->and($attractions["Ripley's Aquarium of Canada"])
        ->url->toBe('https://www.ripleys.com/attractions/ripleys-aquarium-of-canada')
        ->telephone->toBe('6473513474');

    // The website can only credit photos that come from Wikimedia Commons.
    expect($attractions->pluck('image')->all())
        ->each->toStartWith('https://upload.wikimedia.org/wikipedia/commons/')
        ->and($attractions->pluck('url')->all())->each->toMatch('/^https?:/');
});

it('hides attractions from visitors who are not logged in', function () {
    $this->getJson('/api/attractions')->assertUnauthorized();
});
