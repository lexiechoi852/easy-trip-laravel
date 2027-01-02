<?php

namespace App\Console\Commands;

use App\Models\AttractionDraft;
use Illuminate\Console\Command;

class PublishAttractions extends Command
{
    protected $signature = 'attractions:publish {ids* : Wikidata IDs, such as Q134883} {--reject : Hide these drafts instead}';

    protected $description = 'Put imported drafts on the site, or reject them.';

    public function handle(): int
    {
        $result = self::SUCCESS;

        foreach ($this->argument('ids') as $id) {
            $draft = AttractionDraft::where('wikidata_id', $id)->first();
            $problem = match (true) {
                ! $draft => "$id is not a draft.",
                $this->option('reject') => $draft->reject(),
                default => $draft->publish(),
            };

            if ($problem) {
                $this->error($problem);
                $result = self::FAILURE;
            } else {
                $this->line(ucfirst($draft->status)." $draft->name");
            }
        }

        return $result;
    }
}
