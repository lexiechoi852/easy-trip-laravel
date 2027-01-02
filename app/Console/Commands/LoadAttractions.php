<?php

namespace App\Console\Commands;

use App\Models\Attraction;
use App\Services\SavedAttractions;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class LoadAttractions extends Command
{
    protected $signature = 'attractions:load {path='.SavedAttractions::PATH.'}';

    protected $description = 'Put the approved places in the file on the site. Never removes a place.';

    public function handle(): int
    {
        $places = SavedAttractions::read($this->argument('path'));
        $counts = ['added' => 0, 'updated' => 0, 'unchanged' => 0];

        DB::transaction(function () use ($places, &$counts) {
            foreach ($places as $id => $place) {
                $attraction = Attraction::firstOrNew(['wikidata_id' => $id]);

                if (! $attraction->exists && $this->isAlreadyThere($place)) {
                    $this->warn("Skipped {$place['name']}, because the site already has its own.");

                    continue;
                }

                $attraction->fill([
                    'place_id' => '',
                    ...Arr::only($place, SavedAttractions::FIELDS),
                    'address' => $place['address'] ?? '',
                    'postal_code' => $place['postal_code'] ?? '',
                ]);
                $counts[! $attraction->exists ? 'added' : ($attraction->isDirty() ? 'updated' : 'unchanged')]++;
                $attraction->save();
            }
        });

        foreach ($counts as $label => $count) {
            $this->line("$count $label");
        }
        foreach (Attraction::whereNotNull('wikidata_id')->whereNotIn('wikidata_id', $places->keys())->pluck('name') as $name) {
            $this->warn("$name is on the site but not in the file. It was left there.");
        }

        return self::SUCCESS;
    }

    /** Places that were entered by hand have no Wikidata ID. */
    private function isAlreadyThere(array $place): bool
    {
        return Attraction::whereNull('wikidata_id')
            ->whereRaw('lower(name) = lower(?)', [$place['name']])
            ->whereRaw('lower(city) = lower(?)', [$place['city']])
            ->exists();
    }
}
