<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_cannot_change_the_profile(): void
    {
        $this->patchJson('/api/user/password', [
            'current_password' => 'senha-segura',
            'password' => 'nova-senha',
            'password_confirmation' => 'nova-senha',
        ])->assertUnauthorized();

        $this->patchJson('/api/user/avatar', ['avatar' => 'a1'])->assertUnauthorized();
        $this->postJson('/api/user/avatar')->assertUnauthorized();
    }

    public function test_a_user_can_replace_the_password(): void
    {
        $user = User::factory()->create([
            'email' => 'perfil@example.com',
            'password' => 'senha-segura',
        ]);

        $this->actingAs($user)->patchJson('/api/user/password', [
            'current_password' => 'errada',
            'password' => 'nova-senha',
            'password_confirmation' => 'nova-senha',
        ])->assertUnprocessable()->assertJsonValidationErrors(['current_password']);
        $this->assertTrue(Hash::check('senha-segura', $user->fresh()->password));

        $this->actingAs($user)->patchJson('/api/user/password', [
            'current_password' => 'senha-segura',
            'password' => 'curta',
            'password_confirmation' => 'outra',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);

        $this->actingAs($user)->patchJson('/api/user/password', [
            'current_password' => 'senha-segura',
            'password' => 'nova-senha',
            'password_confirmation' => 'nova-senha',
        ])->assertOk()->assertJsonPath('id', $user->id);

        $this->assertTrue(Hash::check('nova-senha', $user->fresh()->password));
    }

    public function test_a_user_can_choose_a_preset_avatar_and_the_ranking_shows_it(): void
    {
        $user = User::factory()->create(['username' => 'perfil', 'state' => 'MG']);

        $this->actingAs($user)->patchJson('/api/user/avatar', ['avatar' => 'xx'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['avatar']);

        $this->actingAs($user)->patchJson('/api/user/avatar', ['avatar' => 'a8'])
            ->assertOk()
            ->assertJsonPath('avatar', 'a8');

        $this->getJson('/api/ranking')->assertOk()->assertJsonPath('data.0.avatar', 'a8');
        $this->getJson('/api/ranking?state=MG')->assertOk()->assertJsonPath('data.0.avatar', 'a8');

        $this->actingAs($user)->patchJson('/api/user/avatar', ['avatar' => null])
            ->assertOk()
            ->assertJsonPath('avatar', null);
        $this->assertNull($user->fresh()->avatar);
    }

    public function test_a_user_can_upload_a_photo_and_return_to_the_empty_square(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['username' => 'foto']);
        $photo = UploadedFile::fake()->createWithContent('rosto.png', tinyPng());

        $this->actingAs($user)->post('/api/user/avatar', ['photo' => $photo])
            ->assertOk()
            ->assertJsonPath('avatar', 'photo');

        $this->assertNotEmpty(Storage::disk('local')->allFiles('avatars'));
        $this->get('/api/users/'.$user->id.'/avatar')->assertOk();

        $this->actingAs($user)->patchJson('/api/user/avatar', ['avatar' => 'a1'])
            ->assertOk()
            ->assertJsonPath('avatar', 'a1');
        $this->assertSame([], Storage::disk('local')->allFiles('avatars'));
        $this->get('/api/users/'.$user->id.'/avatar')->assertNotFound();
    }
}

function tinyPng(): string
{
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);

    if ($png === false) {
        throw new RuntimeException('Não foi possível montar a imagem de teste.');
    }

    return $png;
}
