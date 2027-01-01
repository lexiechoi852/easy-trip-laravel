<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'overlap',
        'start',
        'end',
        'trip_id',
        'attraction_id',
    ];

    protected $casts = [ 'overlap' => 'boolean' ];

    public function scopeScheduled(Builder $query): void
    {
        $query->whereNotNull('start');
    }

    public function scopeUnscheduled(Builder $query): void
    {
        $query->whereNull('start');
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function attraction(): BelongsTo
    {
        return $this->belongsTo(Attraction::class);
    }
}
