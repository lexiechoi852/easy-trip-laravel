<?php

namespace App\Http\Controllers;

use App\Http\Resources\ScheduleItemResource;
use App\Models\Attraction;
use App\Models\ScheduleItem;
use Illuminate\Http\Request;

class ScheduleItemController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {

    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $this->validate($request, [
            'attractionId' => 'required',
            'tripId' => 'required',
        ]);

        $attraction = Attraction::find($validated['attractionId']);

        $trip = $request->user()->trips()->findOrFail($validated['tripId']);

        $schedule_item = ScheduleItem::create([
            'attraction_id' => $attraction->id,
            'trip_id' => $trip->id
        ]);

        return new ScheduleItemResource($schedule_item);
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
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $schedule_item = $request->user()->schedule_items()->findOrFail($id);
        $schedule_item->delete();
        return new ScheduleItemResource($schedule_item);
    }

    public function getForTrip(Request $request, string $trip_id) {
        $schedule_items = $request->user()->trips()->findOrFail($trip_id)->schedule_items;

        return ScheduleItemResource::collection($schedule_items);
    }
}
