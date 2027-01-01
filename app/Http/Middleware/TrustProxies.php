<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application.
     *
     * @var array<int, string>|string|null
     */
    protected $proxies = '*';

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_PROTO;

    /**
     * The website calls the API for its visitors, so without this they would all
     * share the website's address. Only the website knows the secret.
     */
    public function handle(Request $request, Closure $next)
    {
        $secret = (string) config('services.website.secret');
        $visitor = $request->headers->get('X-Visitor-Ip');

        if (
            $secret !== ''
            && hash_equals($secret, (string) $request->headers->get('X-Website-Secret'))
            && filter_var($visitor, FILTER_VALIDATE_IP)
        ) {
            $request->headers->set('X-Forwarded-For', $visitor);
        }

        return parent::handle($request, $next);
    }
}
