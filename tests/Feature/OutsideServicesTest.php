<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Contracts\WritingAssistant;
use Ashraf\SeoPanel\Models\SeoSearchStat;
use Ashraf\SeoPanel\Tests\Support\Editor;
use Ashraf\SeoPanel\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class OutsideServicesTest extends TestCase
{
    private function enableAi(): void
    {
        config(['seo-panel.ai' => ['enabled' => true, 'key' => 'k-secret', 'model' => 'test-model', 'per_minute' => 2] + config('seo-panel.ai')]);
        $this->signIn();
    }

    private function ask(string $field = 'description', string $locale = 'en', array $set = []): array
    {
        $test = Livewire::test(Editor::class, ['page' => $this->goodPage()])->set($set);

        return $test->instance()->suggestWithAi($locale, $field);
    }

    public function test_ai_is_off_by_default_and_calls_nobody(): void
    {
        Http::fake();
        $this->assertNotNull($this->ask()['error']);
        Http::assertNothingSent();
    }

    public function test_ai_returns_clean_suggestions_and_changes_nothing(): void
    {
        $this->enableAi();
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => "1. \"First idea\"\n\n- Second <b>idea</b>\n* Third\n4. Fourth"]]])]);
        $page = $this->goodPage();
        $editor = Livewire::test(Editor::class, ['page' => $page]);
        $this->assertSame(['suggestions' => ['First idea', 'Second <b>idea</b>', 'Third'], 'error' => null], $editor->instance()->suggestWithAi('en', 'description'));
        $editor->assertSet('en_meta_description', $page->en_meta_description);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request->hasHeader('Authorization', 'Bearer k-secret') && $request->hasHeader('anthropic-version')
                && $request['model'] === 'test-model' && $request['max_tokens'] > 0
                && str_contains($request['messages'][0]['content'], 'dryer repair kuwait')
                && str_contains($request['messages'][0]['content'], '110')
                && ! str_contains($request['messages'][0]['content'], '<p>');
        });
    }

    public function test_ai_suggestions_keep_arabic_letters_at_the_ends(): void
    {
        $this->enableAi();
        Http::fake(['*' => Http::response(['content' => [['type' => 'text', 'text' => "١. «تصليح حديث»\n“ثلاجات وثلث”"]]])]);
        $this->assertSame(['تصليح حديث', 'ثلاجات وثلث'], $this->ask()['suggestions']);
    }

    public function test_ai_rejects_unknown_fields_and_limits_requests(): void
    {
        $this->enableAi();
        Http::fake(['*' => Http::response(['content' => [['type' => 'text', 'text' => 'One']]])]);
        $this->assertNotNull($this->ask('password')['error']);
        $this->assertNotNull($this->ask('title', 'fr')['error']);
        $this->assertNull($this->ask('title')['error']);
        $this->assertNull($this->ask('title')['error']);
        $this->assertNotNull($this->ask('title')['error'], 'third within a minute');
        Http::assertSentCount(2);
    }

    public function test_ai_failures_show_a_message_without_details(): void
    {
        $this->enableAi();
        Http::fake(['*' => Http::response(['error' => ['message' => 'bad key k-secret']], 401)]);
        $result = $this->ask();
        $this->assertSame([], $result['suggestions']);
        $this->assertStringNotContainsString('k-secret', $result['error']);

        config(['seo-panel.ai.key' => null]);
        $this->assertNotNull($this->ask()['error']);
        Http::assertSentCount(1);
    }

    public function test_an_app_can_use_its_own_assistant(): void
    {
        $this->enableAi();
        $this->app->bind(WritingAssistant::class, fn () => new class implements WritingAssistant
        {
            public function suggest(string $field, array $context): array
            {
                return [$field.':'.$context['locale']];
            }
        });
        $this->assertSame(['title:en'], $this->ask('title')['suggestions']);
    }

    private function enableSearchConsole(): void
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $key);
        $file = tempnam(sys_get_temp_dir(), 'gsc');
        file_put_contents($file, json_encode(['client_email' => 'bot@x.iam.gserviceaccount.com', 'private_key' => $key, 'token_uri' => 'https://evil.test/token']));
        config(['seo-panel.search_console' => ['site' => 'sc-domain:localhost', 'credentials' => $file]]);
    }

    public function test_search_console_rows_are_merged_by_page(): void
    {
        $this->enableSearchConsole();
        $row = fn (array $keys, int $clicks, int $impressions, float $position) => compact('keys', 'clicks', 'impressions', 'position') + ['ctr' => 0.1];
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/*' => fn ($request) => Http::response(['rows' => match ($request['dimensions']) {
                ['page'] => [
                    $row(['http://localhost/p/a'], 3, 30, 4.0), $row(['http://localhost/p/a?utm=1'], 1, 10, 8.0),
                    $row(['http://localhost/ar/p/%D8%A7'], 0, 5, 20.0), $row(['https://other.test/p/a'], 9, 9, 1.0),
                ],
                default => [$row(['http://localhost/p/a', 'dryer repair'], 2, 20, 3.0), $row(['http://localhost/p/a', 'dryer'], 3, 9, 6.0)],
            }]),
        ]);
        SeoSearchStat::create(['path_hash' => str_repeat('a', 64), 'path' => '/stale', 'clicks' => 1, 'impressions' => 1, 'position' => 1, 'queries' => []]);

        $this->artisan('seo-panel:search-console', ['--days' => 7])->assertSuccessful();

        $this->assertSame(['/ar/p/ا', '/p/a'], SeoSearchStat::orderBy('path')->pluck('path')->all());
        $a = SeoSearchStat::where('path', '/p/a')->sole();
        $this->assertSame([4, 40, 5.0], [$a->clicks, $a->impressions, $a->position]);
        $this->assertSame(['dryer', 'dryer repair'], array_column($a->queries, 'query'));

        Http::assertSent(fn ($request) => $request->url() === 'https://www.googleapis.com/webmasters/v3/sites/sc-domain%3Alocalhost/searchAnalytics/query'
            && $request->hasHeader('Authorization', 'Bearer tok') && $request['startDate'] <= $request['endDate']);
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'oauth2')) {
                return false;
            }
            $claims = json_decode(base64_decode(strtr(explode('.', $request['assertion'])[1], '-_', '+/')), true);

            return $claims['scope'] === 'https://www.googleapis.com/auth/webmasters.readonly' && $claims['aud'] === 'https://oauth2.googleapis.com/token';
        });
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'evil.test'));
    }

    public function test_search_console_errors_keep_the_old_numbers(): void
    {
        $this->artisan('seo-panel:search-console')->assertFailed(); // not configured

        $this->enableSearchConsole();
        SeoSearchStat::create(['path_hash' => str_repeat('a', 64), 'path' => '/old', 'clicks' => 1, 'impressions' => 1, 'position' => 1, 'queries' => []]);
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 't']), '*' => Http::response(['error' => ['message' => 'User does not have sufficient permission']], 403)]);
        $this->artisan('seo-panel:search-console')->expectsOutputToContain('sufficient permission')->assertFailed();
        $this->assertSame(1, SeoSearchStat::count());
    }
}
