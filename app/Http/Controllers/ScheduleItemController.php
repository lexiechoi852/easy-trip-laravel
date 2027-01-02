<?php

namespace App\Http\Controllers;

use App\Http\Resources\ScheduleItemResource;
use Illuminate\Http\Request;

/**
 * Serves the website version that predates unscheduled trip items.
 * Remove it, its resource and its routes once the website uses trip items only.
 */
class ScheduleItemController extends Controller
{
    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $this->validate($request, [
            'attractionId' => 'required|integer|exists:attractions,id',
            'tripId' => 'required|integer',
        ]);

        $trip = $request->user()->trips()->findOrFail($validated['tripId']);

        $trip_item = $trip->trip_items()->create([
            'attraction_id' => $validated['attractionId'],
        ]);

        return new ScheduleItemResource($trip_item);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $trip_item = $request->user()->trip_items()->unscheduled()->findOrFail($id);
        $trip_item->delete();
        return new ScheduleItemResource($trip_item);
    }

    public function getForTrip(Request $request, string $trip_id) {
        $trip = $request->user()->trips()->findOrFail($trip_id);

        return ScheduleItemResource::collection($trip->trip_items()->unscheduled()->orderBy('id')->get());
    }
}
