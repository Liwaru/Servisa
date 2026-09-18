<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ServisaUserProfileSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    private function fields(User $user): array
    {
        return ['nama_lengkap' => 'Nama Profil Uji', 'no_hp' => $user->no_hp, 'email' => 'profil@servisa.test', 'alamat' => 'Alamat Uji Batam'];
    }

    public function test_profile_reads_database_and_dashboard_uses_full_name(): void
    {
        $user = User::factory()->create(['level' => 1, 'nama_lengkap' => 'Nama Uji Batam', 'email' => 'uji@servisa.test', 'alamat' => 'Bengkong Uji']);
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Halo, Nama Uji Batam!');
        $this->get('/dashboard/pelanggan/profil')->assertOk()->assertSee('Nama Uji Batam')->assertSee($user->username)
            ->assertSee($user->no_hp)->assertSee('uji@servisa.test')->assertSee('Bengkong Uji')->assertSee('Aktif')->assertSee('Avatar Nama Uji Batam');
    }

    public function test_missing_full_name_falls_back_to_username(): void
    {
        foreach ([null, '   '] as $name) {
            $user = User::factory()->create(['level' => 1, 'nama_lengkap' => $name]);
            $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Halo, '.$user->username.'!');
        }
    }

    public function test_update_saves_only_own_profile_and_preserves_auth_fields(): void
    {
        $user = User::factory()->create(['level' => 1]);
        $other = User::factory()->create(['level' => 1, 'nama_lengkap' => 'User Lain']);
        $password = $user->password;
        $otherBefore = $other->fresh()->getAttributes();
        $this->actingAs($user)->patch('/dashboard/pelanggan/profil', $this->fields($user) + [
            'id_user' => $other->id_user, 'username' => 'diubah', 'password' => 'diubah', 'level' => 3, 'status_akun' => 'nonaktif',
        ])->assertRedirect('/dashboard/pelanggan/profil');
        $this->assertDatabaseHas('users', ['id_user' => $user->id_user] + $this->fields($user));
        $this->assertSame($password, $user->fresh()->password);
        $this->assertSame($user->username, $user->fresh()->username);
        $this->assertSame(1, $user->fresh()->level);
        $this->assertSame('aktif', $user->fresh()->status_akun);
        $this->assertSame($otherBefore, $other->fresh()->getAttributes());
        $this->actingAs($user->fresh())->get('/dashboard/pelanggan/profil')->assertOk()->assertSee('Nama Profil Uji')->assertSee('Alamat Uji Batam');
        $this->post('/logout');
        $this->post('/login', ['username' => $user->username, 'password' => 'password'])->assertRedirect('/dashboard/pelanggan');
    }

    public function test_phone_and_email_uniqueness_ignore_only_current_custom_primary_key(): void
    {
        $user = User::factory()->create(['level' => 1, 'email' => 'sendiri@servisa.test']);
        $other = User::factory()->create(['level' => 1, 'email' => 'lain@servisa.test']);
        $this->actingAs($user)->patch('/dashboard/pelanggan/profil', array_replace($this->fields($user), ['no_hp' => $other->no_hp, 'email' => $other->email]))
            ->assertSessionHasErrors(['no_hp', 'email']);
        $this->patch('/dashboard/pelanggan/profil', array_replace($this->fields($user), ['email' => $user->email]))->assertSessionHasNoErrors();
        $this->patch('/dashboard/pelanggan/profil', array_replace($this->fields($user), ['email' => null, 'alamat' => null]))->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->email);
    }

    public function test_profile_validates_lengths_email_and_image(): void
    {
        $user = User::factory()->create(['level' => 1]);
        $this->actingAs($user)->patch('/dashboard/pelanggan/profil', [
            'nama_lengkap' => str_repeat('a', 101), 'no_hp' => str_repeat('8', 256), 'email' => 'invalid',
            'alamat' => str_repeat('a', 1001), 'foto_profil' => UploadedFile::fake()->create('payload.txt', 1, 'text/plain'),
        ])->assertSessionHasErrors(['nama_lengkap', 'no_hp', 'email', 'alamat', 'foto_profil']);
        $this->patch('/dashboard/pelanggan/profil', [])->assertSessionHasErrors(['nama_lengkap', 'no_hp']);
    }

    public function test_guests_and_other_roles_cannot_update_customer_profile(): void
    {
        $this->patch('/dashboard/pelanggan/profil', [])->assertRedirect('/login');
        $this->get('/dashboard/pelanggan/profil/foto')->assertRedirect('/login');
        foreach ([2, 3, 4] as $role) {
            $this->actingAs(User::factory()->create(['level' => $role]))->patch('/dashboard/pelanggan/profil', [])->assertForbidden();
        }
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('avatar.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
    }

    public function test_photo_is_stored_as_path_replaced_safely_and_served_only_to_owner(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $user = User::factory()->create(['level' => 1]);
        $this->actingAs($user)->patch('/dashboard/pelanggan/profil', $this->fields($user) + ['foto_profil' => $this->photo()])->assertSessionHasNoErrors();
        $oldPath = $user->fresh()->foto_profil;
        $this->assertStringStartsWith('profile-photos/'.$user->id_user.'/', $oldPath);
        Storage::disk('local')->assertExists($oldPath);
        Storage::disk('public')->assertMissing($oldPath);
        $this->actingAs($user->fresh())->get('/dashboard/pelanggan/profil/foto')->assertOk();
        $this->get('/dashboard/pelanggan/profil')->assertSee('Foto profil Nama Profil Uji');
        $this->patch('/dashboard/pelanggan/profil', $this->fields($user) + ['foto_profil' => $this->photo()])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($user->fresh()->foto_profil);
        Storage::disk('public')->assertMissing($user->fresh()->foto_profil);
        $other = User::factory()->create(['level' => 1]);
        $this->actingAs($other)->get('/dashboard/pelanggan/profil/foto?id_user='.$user->id_user)->assertNotFound();
    }

    public function test_legacy_photo_remains_readable_and_replacement_moves_to_private_storage(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $user = User::factory()->create(['level' => 1]);
        $path = 'profile-photos/'.$user->id_user.'/legacy.png';
        $photo = $this->photo();
        Storage::disk('public')->put($path, file_get_contents($photo->getPathname()));
        $user->update(['foto_profil' => $path]);
        $this->actingAs($user)->get('/dashboard/pelanggan/profil/foto')->assertOk();
        $this->patch('/dashboard/pelanggan/profil', $this->fields($user) + ['foto_profil' => $this->photo()])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($path);
        Storage::disk('local')->assertExists($user->fresh()->foto_profil);
        Storage::disk('public')->assertMissing($user->fresh()->foto_profil);
        $this->actingAs($user->fresh())->get('/dashboard/pelanggan/profil/foto')->assertOk();
    }

    public function test_profile_seed_is_repeatable_and_keeps_existing_values_and_credentials(): void
    {
        $user = User::factory()->create(['username' => 'pelanggan', 'level' => 1, 'alamat' => 'Alamat yang sudah diedit']);
        $before = $user->getAttributes();
        $this->seed(ServisaUserProfileSeeder::class);
        $first = $user->fresh()->getAttributes();
        $this->seed(ServisaUserProfileSeeder::class);
        $this->assertSame($first, $user->fresh()->getAttributes());
        $this->assertSame('Pelanggan Servisa', $first['nama_lengkap']);
        $this->assertSame('pelanggan@servisa.test', $first['email']);
        foreach ($before as $field => $value) {
            $this->assertSame($value, $first[$field]);
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_database_email_unique_constraint_and_multiple_nulls(): void
    {
        User::factory()->count(2)->create(['email' => null]);
        User::factory()->create(['email' => 'unique@servisa.test']);
        $this->expectException(QueryException::class);
        DB::table('users')->whereNull('email')->update(['email' => 'unique@servisa.test']);
    }
}
