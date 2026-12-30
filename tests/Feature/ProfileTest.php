<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_each_role_can_upload_and_remove_a_private_profile_photo(): void
    {
        Storage::fake('local');

        foreach ([User::ROLE_ADMIN, User::ROLE_UNIT_ADMIN, User::ROLE_TPP] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $photo = UploadedFile::fake()->image('profile.png')->size(500);
            $this->actingAs($user)
                ->post(route('profile.photo.update'), [
                    'photo' => $photo,
                ])
                ->assertRedirect(route('profile.edit'))
                ->assertSessionHas('status', 'profile-photo-updated');

            $this->assertNull($user->fresh()->profile_photo_path);
            $storedPhoto = $user->profilePhotoRecord()->firstOrFail();
            $this->assertSame(base64_encode($photo->get()), $storedPhoto->contents);
            $this->assertSame('image/png', $storedPhoto->mime_type);
            $this->assertSame([], Storage::disk('local')->allFiles());

            $this->get(route('profile.photo'))
                ->assertOk()
                ->assertHeader('content-type', 'image/png')
                ->assertContent($photo->get());

            $this->get(route('profile.edit'))
                ->assertOk()
                ->assertSee(route('profile.photo'), false);

            $this->delete(route('profile.photo.delete'))
                ->assertRedirect(route('profile.edit'))
                ->assertSessionHas('status', 'profile-photo-deleted');

            $this->assertNull($user->fresh()->profile_photo_path);
            $this->assertDatabaseMissing('user_profile_photos', ['user_id' => $user->id]);
            $this->assertSame([], Storage::disk('local')->allFiles());
        }
    }

    public function test_profile_photo_upload_is_limited_to_five_megabytes(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->post(route('profile.photo.update'), [
                'photo' => UploadedFile::fake()->image('large.png')->size(5121),
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('photo');

        $this->assertNull($user->fresh()->profile_photo_path);
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
