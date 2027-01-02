<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** An imported place that waits for someone to publish or reject it. */
class AttractionDraft extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'pending'];

    public function attraction(): BelongsTo
    {
        return $this->belongsTo(Attraction::class);
    }

    /** Each of these returns what went wrong, or null. */
    public function publish(): ?string
    {
        if ($this->status !== 'pending') {
            return "$this->name is already $this->status.";
        }
        if (! $this->image) {
            return "$this->name has no photo.";
        }

        DB::transaction(function () {
            $attraction = Attraction::create([
                'name' => $this->name,
                'description' => $this->description,
                'url' => $this->url,
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'place_id' => '',
                'address' => $this->address ?? '',
                'city' => $this->city,
                'postal_code' => $this->postal_code ?? '',
                'image' => $this->image,
                'source_url' => $this->source_url,
                'wikidata_id' => $this->wikidata_id,
            ]);
            $this->update(['status' => 'published', 'attraction_id' => $attraction->id]);
        });

        return null;
    }

    public function reject(): ?string
    {
        if ($this->status !== 'pending') {
            return "$this->name is already $this->status.";
        }
        $this->update(['status' => 'rejected']);

        return null;
    }

    public function undo(): ?string
    {
        if ($this->status === 'published' && ! $this->canUnpublish()) {
            return "$this->name was on the site before the import, or is in someone's trip.";
        }

        DB::transaction(function () {
            $attraction = $this->attraction;
            $this->update(['status' => 'pending', 'attraction_id' => null]);
            $attraction?->delete();
        });

        return null;
    }

    /** Only attractions that came from a draft have a Wikidata ID. */
    public function canUnpublish(): bool
    {
        return ! $this->attraction
            || ($this->attraction->wikidata_id && $this->attraction->trip_items()->doesntExist());
    }

    /** A small version of the photo, at a width Wikimedia allows. */
    public function thumbnail(): ?string
    {
        return $this->image
            ? str_replace('/commons/', '/commons/thumb/', $this->image).'/500px-'.basename($this->image)
            : null;
    }

    public function photoPage(): string
    {
        return 'https://commons.wikimedia.org/wiki/File:'.basename($this->image);
    }
}
