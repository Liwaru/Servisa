<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerProfilePageTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $fields = []): User
    {
        return User::factory()->create(array_replace([
            'level' => 1, 'nama_lengkap' => 'Rani Batam', 'username' => 'rani_akun',
            'no_hp' => '082312340001', 'email' => 'rani@example.test', 'alamat' => 'Alamat dari Database',
            'created_at' => '2024-02-03 10:00:00',
        ], $fields));
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        return new \DOMXPath($dom);
    }

    public function test_profile_header_cards_and_account_values_come_from_database(): void
    {
        $user = $this->user();
        $response = $this->actingAs($user)->get('/dashboard/pelanggan/profil')->assertOk()
            ->assertViewIs('customer.profile')->assertSee('Profil Saya')->assertSee('Informasi Pribadi')->assertSee('Informasi Akun')
            ->assertSee('Rani Batam')->assertSee('@rani_akun')->assertSee('082312340001')->assertSee('rani@example.test')
            ->assertSee('Alamat dari Database')->assertSee('Pelanggan')->assertSee('Aktif')->assertSee('3 Februari 2024')
            ->assertSee('Edit Profil')->assertSee('Simpan Perubahan')->assertSee('Ganti Foto')
            ->assertDontSee('Form pengubahan profil belum tersedia.')->assertDontSee('Kembali ke Beranda');
        $dom = $this->xpath($response->getContent());
        $this->assertSame(2, $dom->query('//*[contains(concat(" ",normalize-space(@class)," ")," profile-info-grid ")]/section')->length);
        $this->assertSame(0, $dom->query('//details[@data-profile-edit and @open]')->length);
        $this->assertSame(1, $dom->query('//*[@aria-label="Avatar Rani Batam"]')->length);
        $this->assertSame(1, $dom->query('//*[@id="customer-navigation"]')->length);
        $this->assertSame(1, $dom->query('//*[@id="dashboard-content"]')->length);
        foreach (['user-round', 'phone', 'mail', 'at-sign', 'shield-check', 'pencil', 'camera', 'check'] as $icon) {
            $response->assertSee('class="lucide lucide-'.$icon.'"', false);
        }
    }

    public function test_missing_values_and_legacy_join_date_have_safe_fallbacks(): void
    {
        $user = $this->user(['nama_lengkap' => null, 'email' => null, 'alamat' => null, 'created_at' => null]);
        $response = $this->actingAs($user)->get('/dashboard/pelanggan/profil')->assertOk()->assertSee('@rani_akun')->assertSee('Avatar rani_akun')->assertSee('Belum diisi');
        $dom = $this->xpath($response->getContent());
        $this->assertSame('-', trim($dom->query('//dt[text()="Bergabung Sejak"]/following-sibling::dd')->item(0)->textContent));
    }

    public function test_disabled_account_cannot_reuse_session_to_open_profile(): void
    {
        $this->actingAs($this->user(['status_akun' => 'nonaktif']))
            ->get('/dashboard/pelanggan/profil')->assertForbidden();
    }

    public function test_edit_form_uses_existing_endpoint_and_only_editable_fields(): void
    {
        $response = $this->actingAs($this->user())->get('/dashboard/pelanggan/profil')->assertOk();
        $dom = $this->xpath($response->getContent());
        $form = $dom->query('//form[@data-profile-form]')->item(0);
        $this->assertStringEndsWith('/dashboard/pelanggan/profil', $form->getAttribute('action'));
        $this->assertSame('multipart/form-data', $form->getAttribute('enctype'));
        foreach (['nama_lengkap', 'no_hp', 'email', 'alamat', 'foto_profil', '_token'] as $field) {
            $this->assertSame(1, $dom->query('.//*[@name="'.$field.'"]', $form)->length);
        }
        foreach (['username', 'level', 'role', 'status_akun', 'id_user', 'password'] as $field) {
            $this->assertSame(0, $dom->query('.//*[@name="'.$field.'"]', $form)->length);
        }
        $this->assertSame('PATCH', $dom->query('.//input[@name="_method"]', $form)->item(0)->getAttribute('value'));
        $this->assertStringContainsString('.webp', $dom->query('.//input[@name="foto_profil"]', $form)->item(0)->getAttribute('accept'));
    }

    public function test_validation_reopens_panel_preserves_input_and_keeps_errors_near_fields(): void
    {
        $user = $this->user(['latitude' => 1.13, 'longitude' => 104.055]);
        $this->actingAs($user)->from('/dashboard/pelanggan/profil')->patch('/dashboard/pelanggan/profil', [
            '_profile_form' => 'profile', 'nama_lengkap' => '<script>unsafe()</script>', 'no_hp' => $user->no_hp,
            'email' => 'invalid-email', 'alamat' => 'Alamat belum disimpan', 'latitude' => 9, 'longitude' => 9,
        ])->assertRedirect('/dashboard/pelanggan/profil')->assertSessionHasErrors('email');
        $response = $this->get('/dashboard/pelanggan/profil')->assertOk()->assertSee('Alamat belum disimpan')->assertDontSee('<script>unsafe()</script>', false);
        $dom = $this->xpath($response->getContent());
        $this->assertSame(1, $dom->query('//details[@data-profile-edit and @open]')->length);
        $this->assertSame('invalid-email', $dom->query('//input[@id="profile-email"]')->item(0)->getAttribute('value'));
        $this->assertSame('true', $dom->query('//input[@id="profile-email"]')->item(0)->getAttribute('aria-invalid'));
        $this->assertNotSame('', trim($dom->query('//*[@id="profile-error-email"]')->item(0)->textContent));
        $this->assertSame('Alamat dari Database', trim($dom->query('//*[@data-location-address]')->item(0)->textContent));
        $this->assertSame('1.1300000', $dom->query('//input[@data-latitude]')->item(0)->getAttribute('value'));
        $this->assertSame('Rani Batam', $user->fresh()->nama_lengkap);
    }

    public function test_location_summary_and_readonly_map_use_saved_coordinates_without_open_editor(): void
    {
        $user = $this->user(['latitude' => 1.13, 'longitude' => 104.055, 'detail_alamat' => 'Pagar biru nomor 8']);
        $response = $this->actingAs($user)->get('/dashboard/pelanggan/profil')->assertOk()->assertSee('Pagar biru nomor 8')->assertSee('Ubah Lokasi')->assertSee('Lokasi ini digunakan sebagai default untuk Panggilan Mekanik.');
        $dom = $this->xpath($response->getContent());
        $map = $dom->query('//*[@data-profile-map-holder]//*[@data-location-readonly]');
        $this->assertSame(1, $map->length);
        $this->assertSame('1.1300000', $map->item(0)->getAttribute('data-latitude'));
        $this->assertSame('104.0550000', $map->item(0)->getAttribute('data-longitude'));
        $this->assertSame(1, $dom->query('//*[@data-location-editor and @hidden]')->length);
        $this->assertSame(1, $dom->query('//*[@data-location-picker]')->length);
    }

    public function test_empty_location_has_compact_state_and_no_rendered_empty_map(): void
    {
        $response = $this->actingAs($this->user(['latitude' => null, 'longitude' => null]))->get('/dashboard/pelanggan/profil')->assertOk()->assertSee('Lokasi utama belum diatur.')->assertSee('Atur Lokasi');
        $dom = $this->xpath($response->getContent());
        $this->assertSame(0, $dom->query('//*[@data-profile-map-holder]//*[@data-location-readonly]')->length);
        $this->assertSame(1, $dom->query('//*[@data-profile-location-empty and not(@hidden)]')->length);
        $this->assertSame(1, $dom->query('//*[@data-location-editor and @hidden]')->length);
    }

    public function test_photo_limit_and_preview_retain_server_validation(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $user = $this->user();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
        $fields = ['_profile_form' => 'profile', 'nama_lengkap' => $user->nama_lengkap, 'no_hp' => $user->no_hp];
        $this->actingAs($user)->patch('/dashboard/pelanggan/profil', $fields + ['foto_profil' => UploadedFile::fake()->createWithContent('large.png', $png.str_repeat("\0", 2049 * 1024))])->assertSessionHasErrors('foto_profil');
        $this->assertNull($user->fresh()->foto_profil);
        $this->patch('/dashboard/pelanggan/profil', $fields + ['foto_profil' => UploadedFile::fake()->createWithContent('avatar.png', $png)])->assertSessionHasNoErrors()->assertSessionHas('success', 'Profil berhasil diperbarui.');
        $this->actingAs($user->fresh())->get('/dashboard/pelanggan/profil')->assertOk()->assertSee('Foto profil Rani Batam')->assertSee('data-profile-photo-preview', false);
    }
}
