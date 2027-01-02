<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    /**
     * Real dates only. Laravel's "date" rule also lets through text such as
     * "2027-01-10 +1 week", which the database refuses with a server error.
     */
    protected const DATE = 'date_format:Y-m-d,Y-m-d H:i:s,Y-m-d\TH:i:s\Z,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:sP,Y-m-d\TH:i:s.vP|after_or_equal:2000-01-01';
}
