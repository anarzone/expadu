<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Takes the public site (landing, guides, tools, waitlist) offline while Expadu is paused
 * (13 Dec 2026). The imprint and the privacy policy sit outside it: the app still runs, and its
 * sign-up page links to the policy. 503 says "back later", so search engines don't take the
 * notice for the site's content. MARKETING_OFFLINE=false brings everything back.
 */
class MarketingOffline
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.marketing_offline')) {
            return $next($request);
        }

        return $request->expectsJson()
            ? response()->json(['message' => 'Expadu’s website is offline for now.'], 503)
            : response()->view('marketing.offline', status: 503);
    }
}
