<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $this->normalizeIdentity($request);

        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9_]+$/', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], $this->messages());

        $user = User::query()->create([
            'name' => $data['username'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json($this->payload($user), 201);
    }

    public function login(Request $request): JsonResponse
    {
        $this->normalizeIdentity($request);

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], $this->messages());

        $this->ensureLoginIsNotRateLimited($request);

        if (! Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ])) {
            RateLimiter::hit($this->loginThrottleKey($request), 60);

            throw ValidationException::withMessages([
                'email' => 'E-mail ou senha inválidos.',
            ]);
        }

        RateLimiter::clear($this->loginThrottleKey($request));
        $request->session()->regenerate();

        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return response()->json($this->payload($user));
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function user(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return response()->json($this->payload($user));
    }

    private function normalizeIdentity(Request $request): void
    {
        $normalized = [];

        if (is_string($request->input('username'))) {
            $normalized['username'] = Str::lower(trim($request->string('username')->toString()));
        }

        if (is_string($request->input('email'))) {
            $normalized['email'] = Str::lower(trim($request->string('email')->toString()));
        }

        if ($normalized !== []) {
            $request->merge($normalized);
        }
    }

    private function ensureLoginIsNotRateLimited(Request $request): void
    {
        $key = $this->loginThrottleKey($request);

        if (! RateLimiter::tooManyAttempts($key, 5)) {
            return;
        }

        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'email' => "Muitas tentativas. Tente novamente em {$seconds} segundos.",
        ])->status(429);
    }

    private function loginThrottleKey(Request $request): string
    {
        return Str::lower($request->string('email')->toString()).'|'.$request->ip();
    }

    /**
     * @return array{id: int, username: string, email: string}
     */
    private function payload(User $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'username.required' => 'Informe um nome de usuário.',
            'username.min' => 'O nome de usuário precisa ter pelo menos 3 caracteres.',
            'username.max' => 'O nome de usuário pode ter no máximo 30 caracteres.',
            'username.regex' => 'Use apenas letras, números e _ no nome de usuário.',
            'username.unique' => 'Este nome de usuário já está em uso.',
            'email.required' => 'Informe um e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Este e-mail já está em uso.',
            'password.required' => 'Informe uma senha.',
            'password.confirmed' => 'A confirmação da senha não confere.',
            'password.min' => 'A senha precisa ter pelo menos 8 caracteres.',
        ];
    }
}
