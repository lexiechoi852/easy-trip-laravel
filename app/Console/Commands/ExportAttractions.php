<?php

namespace App\Console\Commands;

use App\Models\Attraction;
use App\Models\AttractionDraft;
use App\Services\SavedAttractions;
use Illuminate\Console\Command;

class ExportAttractions extends Command
{
    protected $signature = 'attractions:export {path='.SavedAttractions::PATH.'}';

    protected $description = 'Save approved places to a file, which the next release puts on the live site.';

    public function handle(): int
    {
        $path = $this->argument('path');
        $saved = SavedAttractions::read($path);
        $approved = Attraction::whereNotNull('wikidata_id')->get(SavedAttractions::FIELDS)
            ->toBase()->map->only(SavedAttractions::FIELDS)->keyBy('wikidata_id');

        // A place this database has never seen was approved on another one, so it stays.
        $undone = AttractionDraft::where('status', '!=', 'published')->pluck('wikidata_id');
        $kept = $saved->except($approved->keys())->except($undone);
        $removed = $saved->except($approved->keys())->only($undone);

        SavedAttractions::write($path, $approved->union($kept));

        $this->line($approved->count().' approved places saved to '.$path);
        if ($kept->isNotEmpty()) {
            $this->line($kept->count().' more kept from before');
        }
        foreach ($removed as $place) {
            $this->line("Took out {$place['name']}");
        }

        return self::SUCCESS;
    }
}
