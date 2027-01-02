<?php

namespace App\Console\Commands;

use App\Models\Attraction;
use App\Models\AttractionDraft;
use App\Services\OpenPlaces;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ImportAttractions extends Command
{
    protected $signature = 'attractions:import {destination : A city in config/destinations.php}';

    protected $description = 'Save places from open data as drafts. Published attractions are never changed.';

    public function handle(OpenPlaces $openPlaces): int
    {
        $destination = config('destinations.'.$this->argument('destination'));
        if (! isset($destination['latitude'])) {
            $this->error('That city is not in config/destinations.php.');

            return self::FAILURE;
        }

        $attractions = Attraction::where('city', $destination['name'])->get();
        $byId = $attractions->whereNotNull('wikidata_id')->keyBy('wikidata_id');
        $byName = $attractions->whereNull('wikidata_id')->keyBy(fn ($attraction) => Str::lower($attraction->name));
        $counts = ['new' => 0, 'refreshed' => 0, 'already decided' => 0, 'already on the site' => 0];

        foreach ($openPlaces->near($destination) as $place) {
            $draft = AttractionDraft::firstOrNew(['wikidata_id' => $place['wikidata_id']]);
            if ($draft->status !== 'pending') {
                $counts['already decided']++;

                continue;
            }

            if ($place['latitude'] === null) {
                $this->warn("Skipped {$place['name']}, because no source says where it is.");

                continue;
            }

            $attraction = $byId[$place['wikidata_id']] ?? $byName[Str::lower($place['name'])] ?? null;
            $counts[$attraction ? 'already on the site' : ($draft->exists ? 'refreshed' : 'new')]++;
            $draft->fill([
                ...$place,
                'status' => $attraction ? 'published' : 'pending',
                'attraction_id' => $attraction?->id,
            ])->save();
        }

        foreach ($counts as $label => $count) {
            $this->line("$count $label");
        }

        return self::SUCCESS;
    }
}
