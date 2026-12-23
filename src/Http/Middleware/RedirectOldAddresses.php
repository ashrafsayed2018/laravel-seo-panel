<?php

namespace Ashraf\SeoPanel\Http\Middleware;

use Ashraf\SeoPanel\Models\SeoRedirect;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Looks for a redirect only when a page is missing, so normal pages cost nothing and always win. */
class RedirectOldAddresses
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('seo-panel.redirects')
            || ! in_array($response->getStatusCode(), [404, 410], true)
            || ! ($request->isMethod('GET') || $request->isMethod('HEAD'))) {
            return $response;
        }

        try {
            $target = SeoRedirect::target($request->getPathInfo());
        } catch (\Throwable) {
            return $response; // e.g. before the migration has run
        }

        if ($target === null) {
            return $response;
        }

        $url = $request->getSchemeAndHttpHost().$request->getBaseUrl().implode('/', array_map('rawurlencode', explode('/', $target)));
        $query = $request->getQueryString();

        return new RedirectResponse($url.($query ? '?'.$query : ''), 301);
    }
}
