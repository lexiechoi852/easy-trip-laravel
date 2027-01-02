<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Finds places worth visiting in Wikidata, Wikipedia and Wikimedia Commons. */
class OpenPlaces
{
    // The website can only show and credit photos in these formats.
    private const PHOTO = '/^https:\/\/upload\.wikimedia\.org\/.+\.(jpe?g|png|webp)$/i';

    /** @return Collection<int, array> Rows for the attraction_drafts table. Some may lack a position. */
    public function near(array $destination): Collection
    {
        $kinds = $this->kindsNear($destination);
        $entities = $this->entities(collect($kinds)->keys()->merge($destination['also'])->unique());

        $places = $entities
            ->filter(fn ($entity) => isset($entity['sitelinks']['enwiki']) && ! $this->isClosed($entity))
            ->map(fn ($entity) => [
                'wikidata_id' => $entity['id'],
                'kind' => $kinds[$entity['id']] ?? 'Landmark',
                'languages' => $this->countLanguages($entity),
                'article' => $entity['sitelinks']['enwiki']['title'],
                'article_fr' => $entity['sitelinks']['frwiki']['title'] ?? null,
                'name_fr' => $entity['labels']['fr']['value'] ?? null,
                'position' => $this->best($entity, 'P625'),
                'photo' => $this->best($entity, 'P18'),
                'address' => $this->best($entity, 'P6375')['text'] ?? null,
                'postal_code' => $this->best($entity, 'P281'),
                'url' => $this->webAddress($this->best($entity, 'P856')),
            ]);

        $articles = $this->articles('en', $places->pluck('article'));
        $frenchArticles = $this->articles('fr', $places->pluck('article_fr')->filter());
        $photos = $this->photos($places->pluck('photo')->filter());

        return $places->map(function ($place) use ($articles, $frenchArticles, $photos, $destination) {
            $article = $articles[$place['article']] ?? [];
            $position = $place['position'] ?? [
                'latitude' => $article['coordinates'][0]['lat'] ?? null,
                'longitude' => $article['coordinates'][0]['lon'] ?? null,
            ];
            $photo = $photos[$place['photo']] ?? null;

            return [
                ...collect($place)->only('wikidata_id', 'kind', 'languages', 'name_fr', 'address', 'postal_code', 'url'),
                'city' => $destination['name'],
                // Article titles end in "(Toronto)" or ", Toronto" when the name is shared.
                'name' => preg_replace('/ \([^)]*\)$|, '.preg_quote($destination['name'], '/').'$/', '', $place['article']),
                'description' => $this->tidy($article['extract'] ?? ''),
                'description_fr' => $this->tidy($frenchArticles[$place['article_fr']]['extract'] ?? '') ?: null,
                'latitude' => $position['latitude'],
                'longitude' => $position['longitude'],
                'source_url' => 'https://en.wikipedia.org/wiki/'.rawurlencode(str_replace(' ', '_', $place['article'])),
                'image' => $photo['url'] ?? null,
                'image_artist' => $photo['artist'] ?? null,
                'image_licence' => $photo['licence'] ?? null,
            ];
        })->filter(fn ($row) => $row['description'] !== '')->values();
    }

    /** @return array<string, string> Kinds of place by Wikidata ID. */
    private function kindsNear(array $destination): array
    {
        $point = "Point({$destination['longitude']} {$destination['latitude']})";
        $minimum = config('destinations.minimum_languages');
        $types = $this->query(<<<SPARQL
            SELECT ?place ?type WHERE {
              SERVICE wikibase:around {
                ?place wdt:P625 ?position .
                bd:serviceParam wikibase:center "$point"^^geo:wktLiteral ; wikibase:radius "{$destination['radius_km']}" .
              }
              ?place wikibase:sitelinks ?languages ; wdt:P31 ?type .
              FILTER(?languages >= $minimum)
            }
            SPARQL)->groupBy('place')->map(fn ($rows) => $rows->pluck('type'));

        // One query for everything takes over a minute, which Wikidata does not allow.
        $roots = collect(config('destinations.kinds'));
        $kindsByType = $types->flatten()->unique()->chunk(100)->flatMap(fn ($chunk) => $this->query(
            'SELECT DISTINCT ?type ?root WHERE {'
            .' VALUES ?type { '.$chunk->map(fn ($id) => "wd:$id")->join(' ').' }'
            .' VALUES ?root { '.$roots->keys()->map(fn ($id) => "wd:$id")->join(' ').' }'
            .' ?type wdt:P279* ?root }'
        ))->groupBy('type')->map(fn ($rows) => $rows->pluck('root'));

        // A place can be of several kinds. The one listed first in the config wins.
        return $types
            ->map(fn ($ids) => $ids->flatMap(fn ($id) => $kindsByType[$id] ?? []))
            ->map(fn ($found) => $roots->first(fn ($name, $root) => $found->contains($root)))
            ->filter()
            ->all();
    }

    /** @return Collection<int, array<string, string>> */
    private function query(string $sparql): Collection
    {
        $rows = $this->client()->asForm()->accept('application/sparql-results+json')
            ->post('https://query.wikidata.org/sparql', ['query' => $sparql])
            ->json('results.bindings');

        return collect($rows)->map(fn ($row) => array_map(
            fn ($cell) => Str::afterLast($cell['value'], '/'),
            $row,
        ));
    }

    private function entities(Collection $ids): Collection
    {
        return $ids->chunk(50)->flatMap(fn ($chunk) => $this->api('www.wikidata.org', [
            'action' => 'wbgetentities',
            'ids' => $chunk->join('|'),
            'props' => 'labels|claims|sitelinks',
            'languages' => 'fr',
        ])['entities'])->values();
    }

    private function articles(string $language, Collection $titles): Collection
    {
        return $titles->chunk(20)->flatMap(fn ($chunk) => $this->api("$language.wikipedia.org", [
            'action' => 'query',
            'prop' => 'extracts|coordinates',
            'exintro' => 1,
            'explaintext' => 1,
            'exlimit' => 20,
            'colimit' => 'max',
            'titles' => $chunk->join('|'),
        ])['query']['pages'])->keyBy('title');
    }

    /** @return Collection<string, array> Photos by file name. */
    private function photos(Collection $files): Collection
    {
        return $files->chunk(50)->flatMap(fn ($chunk) => $this->api('commons.wikimedia.org', [
            'action' => 'query',
            'prop' => 'imageinfo',
            'iiprop' => 'url|extmetadata',
            'iiextmetadatafilter' => 'Artist|LicenseShortName',
            'titles' => $chunk->map(fn ($file) => "File:$file")->join('|'),
        ])['query']['pages'])
            ->mapWithKeys(fn ($page) => [Str::after($page['title'], ':') => [
                // Wikimedia adds tracking parameters to the address.
                'url' => Str::before($page['imageinfo'][0]['url'] ?? '', '?'),
                'artist' => $this->plainText($page['imageinfo'][0]['extmetadata']['Artist']['value'] ?? '') ?: null,
                'licence' => $page['imageinfo'][0]['extmetadata']['LicenseShortName']['value'] ?? null,
            ]])
            ->filter(fn ($photo) => preg_match(self::PHOTO, $photo['url']));
    }

    private function api(string $host, array $parameters): array
    {
        return $this->client()->asForm()
            ->post("https://$host/w/api.php", [...$parameters, 'format' => 'json', 'formatversion' => 2])
            ->json();
    }

    private function client()
    {
        return Http::withUserAgent(config('services.wikimedia.user_agent'))
            ->timeout(65)
            ->retry(3, fn ($attempt, $error) => 1000 * max(
                10 * $attempt,
                $error instanceof RequestException ? (int) $error->response->header('Retry-After') : 0,
            ));
    }

    /** The value Wikidata prefers, or the first one that is not outdated. */
    private function best(array $entity, string $property): mixed
    {
        return collect($entity['claims'][$property] ?? [])
            ->where('rank', '!=', 'deprecated')
            ->sortBy(fn ($claim) => $claim['rank'] === 'preferred' ? 0 : 1)
            ->first()['mainsnak']['datavalue']['value'] ?? null;
    }

    /** Anyone can edit Wikidata, so only ordinary web links are kept. */
    private function webAddress(?string $url): ?string
    {
        return $url && preg_match('/^https?:\/\//i', $url) ? $url : null;
    }

    private function isClosed(array $entity): bool
    {
        return isset($entity['claims']['P576']) || isset($entity['claims']['P3999']);
    }

    private function countLanguages(array $entity): int
    {
        return collect($entity['sitelinks'])->keys()
            ->filter(fn ($site) => str_ends_with($site, 'wiki') && ! in_array($site, ['commonswiki', 'specieswiki']))
            ->count();
    }

    private function plainText(string $html): string
    {
        return Str::squish(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));
    }

    /** Wikipedia leaves empty brackets where a pronunciation was. */
    private function tidy(string $text): string
    {
        return Str::squish(preg_replace('/\s*\(\s*[;,]*\s*\)/u', '', $text));
    }
}
