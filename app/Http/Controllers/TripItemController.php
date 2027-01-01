<?php

namespace App\Http\Controllers;

use App\Http\Resources\TripItemResource;
use Illuminate\Http\Request;

class TripItemController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $this->validate($request, [
            'overlap' => 'boolean',
            'start' => 'nullable|date|required_with:end',
            'end' => 'nullable|date|after:start|required_with:start',
            'attractionId' => 'required|integer|exists:attractions,id',
            'tripId' => 'required',
        ]);

        $trip = $request->user()->trips()->findOrFail($validated['tripId']);

        $trip_item = $trip->trip_items()->create([
            'overlap' => $validated['overlap'] ?? false,
            'start' => $validated['start'] ?? null,
            'end' => $validated['end'] ?? null,
            'attraction_id' => $validated['attractionId'],
        ]);

        return new TripItemResource($trip_item);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $validated = $this->validate($request, [
            'start' => 'present|nullable|date|required_with:end',
            'end' => 'present|nullable|date|after:start|required_with:start',
        ]);

        $trip_item = $request->user()->trip_items()->findOrFail($id);

        $trip_item->start = $validated['start'];
        $trip_item->end = $validated['end'];

        $trip_item->save();

        return new TripItemResource($trip_item);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $trip_item = $request->user()->trip_items()->findOrFail($id);
        $trip_item->delete();
        return new TripItemResource($trip_item);
    }

    /**
     * Every item of a trip. Items without a start are saved but not scheduled.
     */
    public function getAllForTrip(Request $request, string $trip_id) {
        $trip = $request->user()->trips()->findOrFail($trip_id);

        return TripItemResource::collection($trip->trip_items()->with('attraction')->orderBy('id')->get());
    }

    /**
     * Scheduled items only, for the website version that predates unscheduled items.
     */
    public function getForTrip(Request $request, string $trip_id) {
        $trip = $request->user()->trips()->findOrFail($trip_id);

        return TripItemResource::collection($trip->trip_items()->scheduled()->with('attraction')->orderBy('id')->get());
    }
}
