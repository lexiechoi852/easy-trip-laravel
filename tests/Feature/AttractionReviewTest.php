<?php

use App\Models\Attraction;
use App\Models\AttractionDraft;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\User;
use Database\Seeders\AttractionSeeder;

beforeEach(function () {
    app()->instance('env', 'local');
    $this->withSession(['_token' => 'form-token'])->withHeader('X-CSRF-TOKEN', 'form-token');
});

function draft(array $values = []): AttractionDraft
{
    return AttractionDraft::create([
        'wikidata_id' => 'Q'.(AttractionDraft::count() + 1),
        'city' => 'Toronto',
        'kind' => 'Museum',
        'languages' => 5,
        'name' => 'Art House',
        'description' => 'A house of art.',
        'latitude' => 43.6,
        'longitude' => -79.4,
        'source_url' => 'https://en.wikipedia.org/wiki/Art_House',
        'image' => 'https://upload.wikimedia.org/wikipedia/commons/1/12/Art_House.jpg',
        ...$values,
    ]);
}

it('shows drafts to review, best known first', function () {
    draft(['name' => 'Small Museum', 'languages' => 2]);
    draft(['name' => 'Big Park', 'kind' => 'Park', 'languages' => 20]);
    draft(['name' => 'Old Theatre', 'status' => 'rejected']);

    $this->get('/drafts')->assertOk()
        ->assertSeeInOrder(['To review (', 'Rejected (', 'Big Park', 'Small Museum'])
        ->assertSee('https://upload.wikimedia.org/wikipedia/commons/thumb/1/12/Art_House.jpg/500px-Art_House.jpg')
        ->assertDontSee('Old Theatre');
    $this->get('/drafts?kind=Park')->assertSee('Big Park')->assertDontSee('Small Museum');
    $this->get('/drafts?status=rejected')->assertSee('Old Theatre')->assertDontSee('Big Park');
});

it('publishes, rejects and undoes', function () {
    $draft = draft();

    $this->patch("/drafts/$draft->id", ['status' => 'published'])->assertOk()->assertSee('Undo');
    expect(Attraction::sole())->name->toBe('Art House')->source_url->toBe($draft->source_url);
    $this->patch("/drafts/$draft->id", ['status' => 'published'])->assertStatus(422);
    expect(Attraction::count())->toBe(1);

    $this->patch("/drafts/$draft->id", ['status' => 'pending'])->assertOk()->assertSee('Publish');
    expect(Attraction::count())->toBe(0);

    $this->patch("/drafts/$draft->id", ['status' => 'rejected'])->assertOk();
    expect($draft->refresh()->status)->toBe('rejected')->and(Attraction::count())->toBe(0);
});

it('does not remove an attraction that is in a trip', function () {
    $draft = draft();
    $this->patch("/drafts/$draft->id", ['status' => 'published'])->assertOk();
    $trip = Trip::create([
        'name' => 'Trip', 'city' => 'toronto', 'user_id' => User::factory()->create()->id,
        'start_date' => '2027-01-11', 'end_date' => '2027-01-15',
    ]);
    TripItem::create(['trip_id' => $trip->id, 'attraction_id' => Attraction::sole()->id]);
    $this->patch("/drafts/$draft->id", ['status' => 'pending'])->assertStatus(422)->assertSee('trip');
    expect($draft->refresh()->status)->toBe('published')->and(TripItem::count())->toBe(1);
});

it('does not remove an attraction that was there before the import', function () {
    $this->seed(AttractionSeeder::class);
    $original = Attraction::firstWhere('name', 'Casa Loma');
    $matched = draft(['status' => 'published', 'attraction_id' => $original->id]);
    $this->patch("/drafts/$matched->id", ['status' => 'pending'])->assertStatus(422);
    expect($original->fresh())->not->toBeNull();
});

it('refuses a draft without a photo, and unknown choices', function () {
    $draft = draft(['image' => null]);

    $this->patch("/drafts/$draft->id", ['status' => 'published'])->assertStatus(422)->assertSee('has no photo');
    $this->patchJson("/drafts/$draft->id", ['status' => 'deleted'])->assertStatus(422);
    expect($draft->refresh()->status)->toBe('pending');
});

it('shows imported text as text, not as code', function () {
    draft(['name' => '<script>alert(1)</script>', 'image_artist' => '<img src=x>']);

    $this->get('/drafts')->assertDontSee('<script>alert(1)', false)->assertDontSee('<img src=x>', false);
});

it('does not exist outside a developer\'s computer', function () {
    $draft = draft();
    app()->instance('env', 'production');

    $this->get('/drafts')->assertNotFound();
    $this->patch("/drafts/$draft->id", ['status' => 'published'])->assertNotFound();
    expect(Attraction::count())->toBe(0);
});

it('refuses changes sent from other sites', function () {
    $draft = draft();

    $this->withHeader('X-CSRF-TOKEN', 'wrong')->patch("/drafts/$draft->id", ['status' => 'published'])->assertStatus(419);
    expect(Attraction::count())->toBe(0);
});
