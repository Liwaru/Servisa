<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ServisaUserProfileSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Profil development hanya untuk local/testing.');
        }

        DB::transaction(function (): void {
            foreach ([
                ['pelanggan', 1, 'Pelanggan Servisa', 'Batam Centre, Kota Batam'],
                ['dev_pelanggan_1', 1, 'Pelanggan Nagoya', 'Nagoya, Kota Batam'],
                ['dev_pelanggan_2', 1, 'Pelanggan Baloi', 'Baloi Indah, Kota Batam'],
                ['mekanik', 2, 'Mekanik Servisa', 'Batam Centre, Kota Batam'],
                ['dev_mekanik_1', 2, 'Mekanik Bengkong', 'Bengkong, Kota Batam'],
                ['dev_mekanik_2', 2, 'Mekanik Batu Aji', 'Batu Aji, Kota Batam'],
                ['admin', 3, 'Admin Servisa', 'Batam Centre, Kota Batam'],
                ['pemilik', 4, 'Pemilik Servisa', 'Batam Centre, Kota Batam'],
            ] as [$username, $level, $name, $address]) {
                $user = DB::table('users')->where('username', $username)->where('level', $level)->lockForUpdate()->first();
                if (! $user) {
                    continue;
                }
                $changes = [];
                foreach (['nama_lengkap' => $name, 'email' => $username.'@servisa.test', 'alamat' => $address] as $field => $value) {
                    if (trim((string) $user->$field) === '') {
                        if ($field === 'email' && DB::table('users')->where('email', $value)->where('id_user', '!=', $user->id_user)->exists()) {
                            throw new RuntimeException('Email development sudah digunakan; profil tidak diubah.');
                        }
                        $changes[$field] = $value;
                    }
                }
                // Fill only missing profile fields; preserve credentials, photos and user edits.
                if ($changes) {
                    DB::table('users')->where('id_user', $user->id_user)->update($changes);
                }
            }
        });
    }
}
