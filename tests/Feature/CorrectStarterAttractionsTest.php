<?php

use Database\Seeders\AttractionSeeder;
use Illuminate\Support\Facades\DB;

function correctStarterAttractions(): void
{
    (require database_path('migrations/2027_01_02_000001_correct_starter_attractions.php'))->up();
}

function starterAttractions(): array
{
    return DB::table('attractions')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
}

it('gives an old database the same details as a new one', function () {
    $this->seed(AttractionSeeder::class);
    $correct = starterAttractions();
    $old = [
        'Royal Ontario Museum' => ['url' => 'www.rom.on.ca'],
        'CN Tower' => [
            'url' => 'www.cntower.ca',
            'image' => 'https://www.cntower.ca/sites/default/files/styles/twitter_large_image/public/images/explore-cn-tower%20.jpg.webp?itok=-Jy7_r4f',
        ],
        'Art Gallery of Ontario' => ['url' => 'https://www.ripleyaquariums.com/canada', 'telephone' => '6473513474'],
        "Ripley's Aquarium of Canada" => ['url' => 'https://ago.ca', 'telephone' => '4169796648'],
    ];
    foreach ($old as $name => $details) {
        expect(DB::table('attractions')->where('name', $name)->update($details))->toBe(1);
    }

    correctStarterAttractions();
    expect(starterAttractions())->toBe($correct);
});

it('keeps details that someone has changed since', function () {
    $this->seed(AttractionSeeder::class);
    DB::table('attractions')->where('name', 'CN Tower')->update(['url' => 'https://example.test']);
    $before = starterAttractions();

    correctStarterAttractions();
    expect(starterAttractions())->toBe($before);
});
