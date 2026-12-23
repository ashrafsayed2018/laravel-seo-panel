<?php

namespace Ashraf\SeoPanel\Services;

use Ashraf\SeoPanel\Contracts\SearchConsole;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads Search Console with a Google service account that was added as a user of the property.
 * https://developers.google.com/webmaster-tools/v1/searchanalytics/query
 */
class GoogleSearchConsole implements SearchConsole
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const PAGE_SIZE = 25000;

    private const MAX_PAGES = 4;

    public function rows(string $startDate, string $endDate, array $dimensions): iterable
    {
        $url = 'https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode((string) config('seo-panel.search_console.site')).'/searchAnalytics/query';
        $token = $this->token();

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $response = Http::withToken($token)->acceptJson()->timeout(60)->post($url, [
                'startDate' => $startDate,
                'endDate' => $endDate,
                'dimensions' => $dimensions,
                'rowLimit' => self::PAGE_SIZE,
                'startRow' => $page * self::PAGE_SIZE,
            ]);

            if ($response->failed()) {
                throw new RuntimeException('Search Console: '.($response->json('error.message') ?? 'HTTP '.$response->status()));
            }

            $rows = $response->json('rows') ?? [];
            yield from $rows;

            if (count($rows) < self::PAGE_SIZE) {
                return;
            }
        }
    }

    private function token(): string
    {
        $path = (string) config('seo-panel.search_console.credentials');
        $account = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! isset($account['client_email'], $account['private_key'])) {
            throw new RuntimeException('seo-panel.search_console.credentials must be the path of a service account JSON file.');
        }

        $encode = fn (string $data) => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $unsigned = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$encode(json_encode([
            'iss' => $account['client_email'],
            'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
            'aud' => self::TOKEN_URL,
            'iat' => time(),
            'exp' => time() + 3600,
        ]));

        if (! @openssl_sign($unsigned, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The private key in the service account file is not valid.');
        }

        $response = Http::asForm()->acceptJson()->timeout(30)->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $unsigned.'.'.$encode($signature),
        ]);

        return $response->json('access_token')
            ?? throw new RuntimeException('Google sign-in: '.($response->json('error_description') ?? 'HTTP '.$response->status()));
    }
}
