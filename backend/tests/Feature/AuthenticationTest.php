<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->disableCookieEncryption()
            ->withCredentials()
            ->withHeaders([
                'Origin' => 'http://localhost:5173',
                'Referer' => 'http://localhost:5173/',
            ]);
    }

    public function test_users_can_register_and_are_authenticated(): void
    {
        $response = $this->postJson('/api/register', $this->account());
        $user = User::query()->firstOrFail();

        $response->assertCreated()->assertExactJson([
            'id' => $user->id,
            'username' => 'vitor',
            'email' => 'vitor@example.com',
            'state' => 'SP',
            'avatar' => null,
            'is_admin' => false,
        ]);

        $this->assertAuthenticated('web');
        $this->assertDatabaseHas('users', [
            'username' => 'vitor',
            'email' => 'vitor@example.com',
            'email_verified_at' => null,
            'state' => 'SP',
        ]);
        $this->assertTrue(Hash::check('senha-segura', User::query()->firstOrFail()->password));
        $this->assertFalse($user->fresh()->is_admin);
        Mail::assertNothingSent();
    }

    public function test_registration_cannot_grant_admin(): void
    {
        $this->postJson('/api/register', [...$this->account(), 'is_admin' => true])
            ->assertCreated()
            ->assertJsonPath('is_admin', false);

        $this->assertFalse(User::query()->firstOrFail()->is_admin);
    }

    public function test_registration_requires_valid_unique_identity_and_password_confirmation(): void
    {
        User::factory()->create([
            'username' => 'vitor',
            'email' => 'vitor@example.com',
        ]);

        $this->postJson('/api/register', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username', 'email', 'password', 'state']);

        $this->postJson('/api/register', $this->account(['state' => 'xx']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['state']);

        $this->postJson('/api/register', $this->account([
            'email' => 'vitor',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->postJson('/api/register', $this->account([
            'username' => 'vi',
            'password' => 'curta',
            'password_confirmation' => 'outra',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['username', 'password']);

        $this->postJson('/api/register', $this->account([
            'username' => 'Vitor',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['username']);

        $this->postJson('/api/register', $this->account([
            'username' => 'outro',
            'email' => 'Vitor@example.com',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_users_can_login_and_the_session_is_regenerated(): void
    {
        User::factory()->create([
            'username' => 'vitor',
            'email' => 'vitor@example.com',
            'password' => 'senha-segura',
        ]);

        $started = $this->get('/sanctum/csrf-cookie');
        $started->assertNoContent();
        $this->carryCookies($started);
        $previousSession = $this->cookieValue($started, config('session.cookie'));

        $response = $this->postJson('/api/login', [
            'email' => 'Vitor@example.com',
            'password' => 'senha-segura',
        ]);

        $response->assertOk()->assertExactJson([
            'id' => User::query()->firstOrFail()->id,
            'username' => 'vitor',
            'email' => 'vitor@example.com',
            'state' => null,
            'avatar' => null,
            'is_admin' => false,
        ]);
        $this->assertAuthenticated('web');
        $this->assertNotSame($previousSession, $this->cookieValue($response, config('session.cookie')));
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'vitor@example.com',
            'password' => 'senha-segura',
        ]);

        $this->postJson('/api/login', [
            'email' => 'vitor@example.com',
            'password' => 'senha-errada',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->assertGuest('web');
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        User::factory()->create([
            'email' => 'vitor@example.com',
            'password' => 'senha-segura',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'vitor@example.com',
                'password' => 'senha-errada',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'vitor@example.com',
            'password' => 'senha-segura',
        ])->assertStatus(429)->assertJsonValidationErrors(['email']);
    }

    public function test_authenticated_user_returns_only_public_fields_and_logout_ends_the_session(): void
    {
        $registered = $this->postJson('/api/register', $this->account());
        $registered->assertCreated();
        $this->carryCookies($registered);
        $previousToken = $this->cookieValue($registered, 'XSRF-TOKEN');

        $this->getJson('/api/user')->assertOk()->assertExactJson([
            'id' => User::query()->firstOrFail()->id,
            'username' => 'vitor',
            'email' => 'vitor@example.com',
            'state' => 'SP',
            'avatar' => null,
            'is_admin' => false,
        ]);

        $loggedOut = $this->postJson('/api/logout');
        $loggedOut->assertNoContent();
        $this->assertNotSame($previousToken, $this->cookieValue($loggedOut, 'XSRF-TOKEN'));
        $this->carryCookies($loggedOut);
        // Cada requisição HTTP real recria os guards. O teste reaproveita a mesma instância.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_guests_cannot_read_the_current_user(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_football_routes_remain_public(): void
    {
        foreach (['api/fixtures', 'api/competitions', 'api/status'] as $uri) {
            $route = Route::getRoutes()->match(Request::create('/'.$uri, 'GET'));

            $this->assertNotContains('auth:sanctum', $route->gatherMiddleware());
        }
    }

    public function test_cors_allows_credentials_only_for_local_vite_origins(): void
    {
        foreach (['http://localhost:5173', 'http://localhost:5174', 'http://127.0.0.1:5173', 'http://127.0.0.1:5174'] as $origin) {
            $response = $this->options('/api/login', [], [
                'Origin' => $origin,
                'Access-Control-Request-Method' => 'POST',
            ]);

            $response->assertHeader('Access-Control-Allow-Origin', $origin);
            $response->assertHeader('Access-Control-Allow-Credentials', 'true');
        }

        $rejected = $this->options('/api/login', [], [
            'Origin' => 'http://evil.test',
            'Access-Control-Request-Method' => 'POST',
        ]);

        $this->assertNotSame('http://evil.test', $rejected->headers->get('Access-Control-Allow-Origin'));
        $rejected->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function account(array $overrides = []): array
    {
        return array_merge([
            'username' => 'vitor',
            'email' => 'vitor@example.com',
            'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura',
            'state' => 'sp',
        ], $overrides);
    }

    private function carryCookies(TestResponse $response): void
    {
        foreach ($response->baseResponse->headers->getCookies() as $cookie) {
            $this->withCookie($cookie->getName(), $cookie->getValue());
        }
    }

    private function cookieValue(TestResponse $response, string $name): string
    {
        foreach ($response->baseResponse->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name) {
                return (string) $cookie->getValue();
            }
        }

        $this->fail("Cookie {$name} não foi enviado.");
    }
}
