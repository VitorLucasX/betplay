<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Avatars;
use App\Support\BrazilianStates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Validation\Rule;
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
            'state' => ['required', 'string', Rule::in(BrazilianStates::CODES)],
        ], $this->messages());

        $user = User::query()->create([
            'name' => $data['username'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => $data['password'],
            'state' => $data['state'],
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

    public function update(Request $request): JsonResponse
    {
        if (is_string($request->input('state'))) {
            $request->merge([
                'state' => strtoupper(trim($request->string('state')->toString())),
            ]);
        }

        $data = $request->validate([
            'state' => ['required', 'string', Rule::in(BrazilianStates::CODES)],
        ], [
            'state.required' => 'Informe seu estado.',
            'state.in' => 'Informe uma UF válida.',
        ]);

        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $user->state = $data['state'];
        $user->save();

        return response()->json($this->payload($user));
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'current_password.required' => 'Informe a senha atual.',
            'password.required' => 'Informe a nova senha.',
            'password.confirmed' => 'A confirmação da senha não confere.',
            'password.min' => 'A senha precisa ter pelo menos 8 caracteres.',
        ]);

        $user = $this->authenticated($request);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'A senha atual não confere.',
            ]);
        }

        $user->password = $data['password'];
        $user->save();

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return response()->json($this->payload($user));
    }

    public function avatar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'avatar' => ['present', 'nullable', 'string', Rule::in(Avatars::PRESETS)],
        ], [
            'avatar.in' => 'Escolha um avatar da lista.',
        ]);

        $user = $this->authenticated($request);
        $this->deletePhoto($user);
        $user->avatar = $data['avatar'];
        $user->save();

        return response()->json($this->payload($user));
    }

    public function photo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'photo.required' => 'Escolha uma imagem.',
            'photo.image' => 'Envie uma imagem JPG, PNG ou WebP.',
            'photo.mimes' => 'Envie uma imagem JPG, PNG ou WebP.',
            'photo.max' => 'A imagem pode ter no máximo 2 MB.',
        ]);

        $user = $this->authenticated($request);
        $extension = match ($data['photo']->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        if ($extension === null) {
            throw ValidationException::withMessages([
                'photo' => 'Envie uma imagem JPG, PNG ou WebP.',
            ]);
        }

        $this->deletePhoto($user);
        $data['photo']->storeAs('avatars', $user->id.'.'.$extension);
        $user->avatar = Avatars::PHOTO;
        $user->save();

        return response()->json($this->payload($user));
    }

    public function showAvatar(User $user): StreamedResponse
    {
        if ($user->avatar !== Avatars::PHOTO) {
            abort(404);
        }

        $path = $this->photoPath($user);

        if ($path === null) {
            abort(404);
        }

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'no-cache',
        ]);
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

        if (is_string($request->input('state'))) {
            $normalized['state'] = strtoupper(trim($request->string('state')->toString()));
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
     * @return array{id: int, username: string, email: string, state: ?string, avatar: ?string, is_admin: bool}
     */
    private function payload(User $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'state' => $user->state,
            'avatar' => $user->avatar,
            'is_admin' => $user->is_admin,
        ];
    }

    private function authenticated(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function deletePhoto(User $user): void
    {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
            Storage::disk('local')->delete($this->photoName($user, $extension));
        }
    }

    private function photoPath(User $user): ?string
    {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
            $path = $this->photoName($user, $extension);

            if (Storage::disk('local')->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private function photoName(User $user, string $extension): string
    {
        return 'avatars/'.$user->id.'.'.$extension;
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
            'state.required' => 'Informe seu estado.',
            'state.in' => 'Informe uma UF válida.',
        ];
    }
}
