<?php

namespace App\Services;

use Illuminate\Support\Collection;

/** The file that carries approved places from your computer to the live site. */
class SavedAttractions
{
    public const PATH = 'database/data/attractions.json';

    public const FIELDS = [
        'wikidata_id', 'name', 'city', 'description', 'latitude', 'longitude',
        'address', 'postal_code', 'url', 'image', 'source_url',
    ];

    private const REQUIRED = ['wikidata_id', 'name', 'city', 'description', 'latitude', 'longitude', 'image', 'source_url'];

    /** @return Collection<string, array> Places by Wikidata ID. */
    public static function read(string $path): Collection
    {
        if (! is_file(base_path($path))) {
            return collect();
        }

        $places = collect(json_decode(file_get_contents(base_path($path)), true, flags: JSON_THROW_ON_ERROR));
        foreach ($places as $number => $place) {
            foreach (self::REQUIRED as $field) {
                if (blank($place[$field] ?? null)) {
                    throw new \UnexpectedValueException('Place '.($number + 1).' ('.($place['name'] ?? 'no name').") in $path has no $field.");
                }
            }
        }
        if ($twice = $places->duplicates('wikidata_id')->first()) {
            throw new \UnexpectedValueException("$twice is in $path twice.");
        }

        return $places->keyBy('wikidata_id');
    }

    /** Sorted, so that a change to one place is a small change to the file. */
    public static function write(string $path, Collection $places): void
    {
        $json = json_encode(
            $places->sortBy([['city', 'asc'], ['name', 'asc'], ['wikidata_id', 'asc']])->values(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        if (! is_dir(dirname(base_path($path)))) {
            mkdir(dirname(base_path($path)), recursive: true);
        }
        file_put_contents(base_path($path), $json."\n");
    }
}
