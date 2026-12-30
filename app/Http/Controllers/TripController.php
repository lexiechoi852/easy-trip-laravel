<?php

namespace App\Http\Controllers;

use App\Http\Resources\TripResource;
use Illuminate\Http\Request;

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
            'name' => 'required',
            'city' => 'required',
            'startDate' => 'required',
            'endDate' => 'required',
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
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }

    public function getForUser(Request $request, string $user_id) {
        abort_unless($user_id === (string) $request->user()->id, 404);

        return $this->index($request);
    }
}
