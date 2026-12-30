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
            'overlap' => 'required|boolean',
            'start' => 'required',
            'end' => 'required',
            'attractionId' => 'required',
            'tripId' => 'required',
        ]);

        $trip = $request->user()->trips()->findOrFail($validated['tripId']);

        $trip_item = $trip->trip_items()->create([
            'overlap' => $validated['overlap'],
            'start' => $validated['start'],
            'end' => $validated['end'],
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
            'start' => 'required',
            'end' => 'required',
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

    public function getForTrip(Request $request, string $trip_id) {
        $trip_items = $request->user()->trips()->findOrFail($trip_id)->trip_items;

        return TripItemResource::collection($trip_items);
    }
}
