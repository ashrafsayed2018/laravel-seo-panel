<?php

namespace Ashraf\SeoPanel\Http\Middleware;

use Ashraf\SeoPanel\Models\SeoNotFound;
use Ashraf\SeoPanel\Models\SeoRedirect;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Works only when a page is missing, so normal pages cost nothing and always win. */
class HandleMissingPages
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! in_array($response->getStatusCode(), [404, 410], true)
            || ! ($request->isMethod('GET') || $request->isMethod('HEAD'))) {
            return $response;
        }

        try {
            if (config('seo-panel.redirects') && $target = SeoRedirect::target($request->getPathInfo())) {
                $url = $request->getSchemeAndHttpHost().$request->getBaseUrl().implode('/', array_map('rawurlencode', explode('/', $target)));
                $query = $request->getQueryString();

                return new RedirectResponse($url.($query ? '?'.$query : ''), 301);
            }

            // 410 means the site already knows the page is gone
            if (config('seo-panel.not_found.enabled') && $response->getStatusCode() === 404) {
                SeoNotFound::record($request->getPathInfo(), $request->headers->get('referer'));
            }
        } catch (\Throwable) {
            // e.g. before the migration has run: the visitor still gets the normal 404 page
        }

        return $response;
    }
}
