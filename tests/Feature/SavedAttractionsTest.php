<?php

use App\Models\Attraction;
use App\Models\AttractionDraft;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\User;
use App\Services\SavedAttractions;
use Database\Seeders\AttractionSeeder;

beforeEach(function () {
    $this->path = 'storage/framework/testing/attractions-'.uniqid().'.json';
});

afterEach(fn () => @unlink(base_path($this->path)));

function approve(string $id, string $name, array $values = []): AttractionDraft
{
    $draft = AttractionDraft::create([
        'wikidata_id' => $id,
        'city' => 'Toronto',
        'kind' => 'Museum',
        'languages' => 5,
        'name' => $name,
        'description' => "About $name, a café.",
        'latitude' => 43.632778,
        'longitude' => -79.418611,
        'source_url' => "https://en.wikipedia.org/wiki/$id",
        'image' => "https://upload.wikimedia.org/wikipedia/commons/1/12/$id.jpg",
        ...$values,
    ]);
    $draft->publish();

    return $draft;
}

/** Stands in for the live database, which has only the starter attractions. */
function startLiveSite(): void
{
    AttractionDraft::query()->delete();
    Attraction::query()->delete();
    test()->seed(AttractionSeeder::class);
}

it('carries approved places to another database, and only those', function () {
    $this->seed(AttractionSeeder::class);
    approve('Q1', 'Art House', ['address' => '1 Main Street', 'url' => 'https://art.example']);
    approve('Q2', 'Bell Tower')->undo();
    $fields = SavedAttractions::FIELDS;
    $approved = Attraction::firstWhere('wikidata_id', 'Q1')->only($fields);
    $this->artisan("attractions:export $this->path")->expectsOutput("1 approved places saved to $this->path")->assertSuccessful();

    startLiveSite();
    $before = Attraction::orderBy('id')->get()->toArray();
    $this->artisan("attractions:load $this->path")->expectsOutput('1 added')->assertSuccessful();

    expect(Attraction::firstWhere('wikidata_id', 'Q1')->only($fields))->toBe($approved)
        ->and(Attraction::whereNull('wikidata_id')->orderBy('id')->get()->toArray())->toBe($before)
        ->and(Attraction::count())->toBe(7);
});

it('adds nothing twice, and updates a corrected place without touching trips', function () {
    approve('Q1', 'Art House');
    $this->artisan("attractions:export $this->path");
    startLiveSite();
    $this->artisan("attractions:load $this->path");
    $attraction = Attraction::firstWhere('wikidata_id', 'Q1');
    $trip = Trip::create([
        'name' => 'Trip', 'city' => 'toronto', 'user_id' => User::factory()->create()->id,
        'start_date' => '2027-01-11', 'end_date' => '2027-01-15',
    ]);
    TripItem::create(['trip_id' => $trip->id, 'attraction_id' => $attraction->id]);

    $this->artisan("attractions:load $this->path")->expectsOutput('0 added')->expectsOutput('1 unchanged');

    file_put_contents(base_path($this->path), str_replace('About Art House', 'My words on Art House', file_get_contents(base_path($this->path))));
    $this->artisan("attractions:load $this->path")->expectsOutput('1 updated');
    expect($attraction->refresh()->description)->toBe('My words on Art House, a café.')
        ->and(TripItem::sole()->attraction_id)->toBe($attraction->id);
});

it('leaves a hand-entered place with the same name alone', function () {
    approve('Q1', 'CASA LOMA');
    $this->artisan("attractions:export $this->path");
    startLiveSite();

    $this->artisan("attractions:load $this->path")
        ->expectsOutput('Skipped CASA LOMA, because the site already has its own.')->assertSuccessful();
    expect(Attraction::count())->toBe(6);
});

it('takes an undone place out of the file, but not off the site', function () {
    $draft = approve('Q1', 'Art House');
    $this->artisan("attractions:export $this->path");
    $draft->undo();
    $this->artisan("attractions:export $this->path")->expectsOutput('Took out Art House');

    Attraction::create([...$draft->only(array_diff(SavedAttractions::FIELDS, ['address', 'postal_code'])), 'place_id' => '', 'address' => '', 'postal_code' => '']);
    $this->artisan("attractions:load $this->path")
        ->expectsOutput('Art House is on the site but not in the file. It was left there.');
    expect(Attraction::count())->toBe(1);
});

it('keeps places that were approved on another database', function () {
    approve('Q1', 'Art House');
    $this->artisan("attractions:export $this->path");
    startLiveSite();
    approve('Q2', 'Bell Tower');

    $this->artisan("attractions:export $this->path")->expectsOutput('1 more kept from before');
    expect(SavedAttractions::read($this->path)->pluck('name')->all())->toBe(['Art House', 'Bell Tower']);
});

it('adds nothing when one place in the file is broken', function () {
    approve('Q1', 'Art House');
    approve('Q2', 'Bell Tower');
    $this->artisan("attractions:export $this->path");
    startLiveSite();
    $places = json_decode(file_get_contents(base_path($this->path)), true);
    unset($places[1]['image']);
    file_put_contents(base_path($this->path), json_encode($places));

    expect(fn () => $this->artisan("attractions:load $this->path")->run())
        ->toThrow(UnexpectedValueException::class, 'Place 2 (Bell Tower)');
    expect(Attraction::count())->toBe(6);
});

it('can release without any approved places', function () {
    $this->artisan("attractions:load $this->path")->expectsOutput('0 added')->assertSuccessful();
});

it('has a file that loads next to the starter attractions', function () {
    $this->seed(AttractionSeeder::class);
    $this->artisan('attractions:load')->assertSuccessful();
    $places = SavedAttractions::read(SavedAttractions::PATH);

    expect(Attraction::whereNotNull('wikidata_id')->count())->toBe($places->count());
    foreach ($places as $place) {
        expect($place['image'])->toMatch('/^https:\/\/upload\.wikimedia\.org\/.+\.(jpe?g|png|webp)$/i')
            ->and($place['source_url'])->toStartWith('https://en.wikipedia.org/wiki/')
            ->and($place['url'] ?? 'https://')->toMatch('/^https?:\/\//i')
            ->and(strlen($place['url'] ?? ''))->toBeLessThan(256);
    }
});
