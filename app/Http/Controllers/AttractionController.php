<?php

namespace App\Http\Controllers;

use App\Http\Resources\AttractionResource;
use App\Models\Attraction;

class AttractionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $attractions = Attraction::with('opening_hours')->get();
        return AttractionResource::collection($attractions);
    }
}
