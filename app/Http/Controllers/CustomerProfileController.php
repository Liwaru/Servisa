<?php

namespace App\Http\Controllers;

use App\Services\CallLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CustomerProfileController extends Controller
{
    public function updateLocation(Request $request, CallLocationService $locations): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'alamat' => ['required', 'string', 'max:1000'],
            'detail_alamat' => ['nullable', 'string', 'max:500'],
        ]);
        $locations->quote((float) $data['latitude'], (float) $data['longitude']);
        $request->user()->update($data);

        return $request->expectsJson() ? response()->json(['message' => 'Lokasi utama berhasil disimpan.'])
            : redirect()->route('dashboard.pelanggan.section', 'profil')->with('success', 'Lokasi utama berhasil disimpan.');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'no_hp' => ['required', 'string', 'max:255', Rule::unique('users', 'no_hp')->ignore($user->id_user, 'id_user')],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id_user, 'id_user')],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'foto_profil' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        unset($data['foto_profil']);
        $newPath = null;
        $oldPath = null;
        $oldDisk = null;
        try {
            if ($request->hasFile('foto_profil')) {
                $newPath = $request->file('foto_profil')->store('profile-photos/'.$user->id_user, 'local');
                abort_unless($newPath, 500, 'Foto profil gagal disimpan.');
                $data['foto_profil'] = $newPath;
            }
            DB::transaction(function () use ($user, $data, &$oldPath, &$oldDisk): void {
                $current = $user->newQuery()->whereKey($user->id_user)->lockForUpdate()->firstOrFail();
                $oldPath = $current->foto_profil;
                $oldDisk = $current->profilePhotoDisk();
                // Only validated profile fields; supplied IDs, roles and passwords are ignored.
                $current->update($data);
            });
        } catch (Throwable $error) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $error;
        }
        if ($newPath && $oldPath && $oldDisk && $this->ownedPhoto($oldPath, $user->id_user)
            && ! $user->newQuery()->where('foto_profil', $oldPath)->exists()) {
            Storage::disk($oldDisk)->delete($oldPath);
        }

        return redirect()->route('dashboard.pelanggan.section', 'profil')->with('success', 'Profil berhasil diperbarui.');
    }

    public function photo(Request $request): StreamedResponse
    {
        $user = $request->user();
        $path = $user->foto_profil;
        $disk = $user->profilePhotoDisk();
        abort_unless($disk, 404);

        return Storage::disk($disk)->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function ownedPhoto(string $path, int $id): bool
    {
        return (bool) preg_match('#^profile-photos/'.$id.'/[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)$#', $path);
    }
}
