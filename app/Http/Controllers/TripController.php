<?php

namespace App\Http\Controllers;

use App\Http\Resources\TripResource;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class TripController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return TripResource::collection($request->user()->trips);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $this->validate($request, [
            'name' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'startDate' => 'required|' . self::DATE,
            'endDate' => 'required|' . self::DATE . '|after_or_equal:startDate',
        ]);

        $trip = $request->user()->trips()->create([
            'name' => $validated['name'],
            'city' => $validated['city'],
            'start_date' => $validated['startDate'],
            'end_date' => $validated['endDate'],
        ]);

        return new TripResource($trip);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        return new TripResource($request->user()->trips()->findOrFail($id));
    }

    /**
     * Changes only the fields that are sent. The dates go together, so they can be compared.
     */
    public function update(Request $request, string $id)
    {
        $validated = $this->validate($request, [
            'name' => 'required_without_all:city,startDate,endDate|string|max:255',
            'city' => 'string|max:255',
            'startDate' => 'required_with:endDate|' . self::DATE,
            'endDate' => 'required_with:startDate|' . self::DATE . '|after_or_equal:startDate',
        ]);

        $trip = $request->user()->trips()->findOrFail($id);
        $trip->update(Arr::mapWithKeys($validated, fn ($value, $field) => [Str::snake($field) => $value]));

        return new TripResource($trip);
    }

    /**
     * Remove the specified resource from storage. The database deletes its items too.
     */
    public function destroy(Request $request, string $id)
    {
        $trip = $request->user()->trips()->findOrFail($id);
        $trip->delete();

        return new TripResource($trip);
    }

    public function getForUser(Request $request, string $user_id) {
        abort_unless($user_id === (string) $request->user()->id, 404);

        return $this->index($request);
    }
}
