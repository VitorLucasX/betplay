<?php

namespace Tests\Feature;

use App\Services\ApiFootballClient;
use App\Services\ApiFootballException;
use App\Services\Betting\ApiFootballFixtureLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FreshFixtureLookupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.api_football.key' => 'teste']);
    }

    public function test_confirmation_reads_the_original_status_by_fixture_id_without_reusing_a_cached_board(): void
    {
        Http::fake([
            '*' => Http::response($this->payload('PST')),
        ]);

        $first = app(ApiFootballFixtureLookup::class)->find(1557496);
        $second = app(ApiFootballFixtureLookup::class)->find(1557496);

        $this->assertNotNull($first);
        $this->assertSame('postponed', $first->status);
        $this->assertSame('2026-12-05T21:00:00+00:00', $first->kickoff->toIso8601String());
        $this->assertNotNull($second);
        $this->assertSame('postponed', $second->status);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'fixtures')
            && str_contains($request->url(), 'id=1557496'));
    }

    public function test_a_failed_fixture_query_raises_a_controlled_api_error(): void
    {
        Http::fake([
            '*' => Http::response('indisponivel', 503),
        ]);

        $this->expectException(ApiFootballException::class);

        app(ApiFootballFixtureLookup::class)->find(1557496);
    }

    public function test_the_minute_quota_stops_a_fixture_query_before_the_request(): void
    {
        Cache::store('database')->put(
            'api-football:quota:minute:'.now()->format('YmdHi'),
            8,
            now()->addMinute(),
        );
        Http::fake();

        try {
            app(ApiFootballClient::class)->fixture(1557496);
            $this->fail('O limite por minuto deveria impedir a consulta.');
        } catch (ApiFootballException $exception) {
            $this->assertSame(429, $exception->statusCode());
            $this->assertStringContainsString('minuto', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_cancelled_short_code_stays_visible_to_the_betting_rules(): void
    {
        Http::fake([
            '*' => Http::response($this->payload('CANC')),
        ]);

        $quote = app(ApiFootballFixtureLookup::class)->find(1557496);

        $this->assertNotNull($quote);
        $this->assertSame('cancelled', $quote->status);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $short): array
    {
        return [
            'errors' => [],
            'response' => [[
                'fixture' => [
                    'id' => 1557496,
                    'date' => '2026-12-05T21:00:00+00:00',
                    'status' => ['short' => $short],
                ],
                'league' => ['id' => 39, 'name' => 'Premier League'],
                'teams' => [
                    'home' => ['id' => 1, 'name' => 'Tottenham'],
                    'away' => ['id' => 2, 'name' => 'Fulham'],
                ],
                'goals' => ['home' => null, 'away' => null],
            ]],
        ];
    }
}
