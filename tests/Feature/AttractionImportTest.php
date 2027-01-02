<?php

use App\Models\Attraction;
use App\Models\AttractionDraft;
use App\Models\User;
use Database\Seeders\AttractionSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const ENTITY = 'http://www.wikidata.org/entity/';

function place(string $id, string $title, array $claims = []): array
{
    return [
        'id' => $id,
        'labels' => ['fr' => ['value' => "$title (fr)"]],
        'sitelinks' => [
            'enwiki' => ['title' => $title],
            'frwiki' => ['title' => "$title (fr)"],
            'commonswiki' => ['title' => $title],
        ],
        'claims' => collect([
            'P625' => ['latitude' => 43.6, 'longitude' => -79.4],
            'P18' => "$title.jpg",
            ...$claims,
        ])->filter()->map(fn ($value) => [
            ['rank' => 'deprecated', 'mainsnak' => ['datavalue' => ['value' => 'outdated']]],
            ['rank' => 'normal', 'mainsnak' => ['datavalue' => ['value' => $value]]],
        ])->all(),
    ];
}

/** Answers like Wikidata, Wikipedia and Commons. */
function fakeOpenData(array $places, string $text = 'is a place ( ) in Toronto.'): void
{
    config(['destinations.toronto.also' => [], 'destinations.kinds' => ['Q33506' => 'Museum']]);
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::preventStrayRequests();

    $cell = fn ($id) => ['value' => ENTITY.$id];
    Http::fake([
        'query.wikidata.org/*' => fn (Request $request) => Http::response(['results' => ['bindings' => str_contains($request['query'], 'wikibase:around')
            ? [...array_map(fn ($place) => ['place' => $cell($place['id']), 'type' => $cell('Q207694')], $places), ['place' => $cell('Q172'), 'type' => $cell('Q515')]]
            : [['type' => $cell('Q207694'), 'root' => $cell('Q33506')]]]]),
        'www.wikidata.org/*' => fn (Request $request) => Http::response(['entities' => collect($places)->keyBy('id')->only(explode('|', $request['ids']))->all()]),
        '*.wikipedia.org/*' => fn (Request $request) => Http::response(['query' => ['pages' => array_map(
            fn ($title) => ['title' => $title, 'extract' => "$title $text"],
            explode('|', $request['titles']),
        )]]),
        'commons.wikimedia.org/*' => fn (Request $request) => Http::response(['query' => ['pages' => array_map(
            fn ($title) => ['title' => $title, 'imageinfo' => [[
                'url' => 'https://upload.wikimedia.org/wikipedia/commons/1/12/'.rawurlencode(substr($title, 5)).'?utm_source=test',
                'extmetadata' => ['Artist' => ['value' => '<a href="#">Ann &amp; Bo</a>'], 'LicenseShortName' => ['value' => 'CC BY-SA 4.0']],
            ]]],
            explode('|', $request['titles']),
        )]]),
    ]);
}

function listedNames(): array
{
    return test()->actingAs(User::factory()->create(), 'sanctum')
        ->getJson('/api/attractions')->assertOk()->json('data.*.name');
}

it('saves places as drafts that visitors do not see', function () {
    fakeOpenData([place('Q1', 'Art House (Toronto)', [
        'P6375' => ['text' => '1 Main Street'],
        'P856' => 'javascript:alert(1)',
    ])]);

    $this->artisan('attractions:import toronto')->expectsOutput('1 new')->assertSuccessful();

    expect(AttractionDraft::sole())
        ->name->toBe('Art House')
        ->status->toBe('pending')
        ->kind->toBe('Museum')
        ->languages->toBe(2)
        ->description->toBe('Art House (Toronto) is a place in Toronto.')
        ->latitude->toBe(43.6)
        ->address->toBe('1 Main Street')
        ->url->toBeNull()
        ->source_url->toBe('https://en.wikipedia.org/wiki/Art_House_%28Toronto%29')
        ->image->toBe('https://upload.wikimedia.org/wikipedia/commons/1/12/Art%20House%20%28Toronto%29.jpg')
        ->image_artist->toBe('Ann & Bo')
        ->image_licence->toBe('CC BY-SA 4.0');
    expect(listedNames())->toBe([]);
});

it('publishes a draft, and keeps later edits when the import runs again', function () {
    fakeOpenData([place('Q1', 'Art House'), place('Q2', 'Bell Tower')]);
    $this->artisan('attractions:import toronto');
    $this->artisan('attractions:publish Q1')->expectsOutput('Published Art House')->assertSuccessful();
    expect(listedNames())->toBe(['Art House']);

    Attraction::sole()->update(['description' => 'My own words.']);
    fakeOpenData([place('Q1', 'Art House'), place('Q2', 'Bell Tower')], 'has new text.');
    $this->artisan('attractions:import toronto')
        ->expectsOutput('0 new')
        ->expectsOutput('1 refreshed')
        ->expectsOutput('1 already decided');

    expect(Attraction::sole()->description)->toBe('My own words.')
        ->and(AttractionDraft::count())->toBe(2)
        ->and(AttractionDraft::firstWhere('wikidata_id', 'Q2')->description)->toBe('Bell Tower has new text.');
});

it('does not bring back a rejected draft', function () {
    fakeOpenData([place('Q1', 'Art House')]);
    $this->artisan('attractions:import toronto');
    $this->artisan('attractions:publish Q1 --reject')->assertSuccessful();
    $this->artisan('attractions:import toronto')->expectsOutput('1 already decided');

    $this->artisan('attractions:publish Q1')->assertFailed();
    expect(listedNames())->toBe([]);
});

it('recognizes attractions that are already on the site', function () {
    $this->seed(AttractionSeeder::class);
    fakeOpenData([place('Q1', 'Casa Loma')]);

    $this->artisan('attractions:import toronto')->expectsOutput('1 already on the site');

    expect(AttractionDraft::sole()->attraction->name)->toBe('Casa Loma')
        ->and(Attraction::count())->toBe(6);
});

it('leaves out closed places, and names those without a position', function () {
    fakeOpenData([
        place('Q1', 'Closed Museum', ['P3999' => ['time' => '+2024-06-21T00:00:00Z']]),
        place('Q2', 'Lost Museum', ['P625' => null]),
    ]);

    $this->artisan('attractions:import toronto')
        ->expectsOutput('Skipped Lost Museum, because no source says where it is.');

    expect(AttractionDraft::count())->toBe(0);
});

it('refuses to publish a place without a photo', function () {
    fakeOpenData([place('Q1', 'Art House', ['P18' => null])]);
    $this->artisan('attractions:import toronto');

    $this->artisan('attractions:publish Q1')->expectsOutput('Art House has no photo.')->assertFailed();
    expect(listedNames())->toBe([]);
});

it('explains an unknown city', function () {
    $this->artisan('attractions:import atlantis')->assertFailed();
    $this->artisan('attractions:import kinds')->assertFailed();
});
