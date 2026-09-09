<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('nama_lengkap', 100)->nullable();
            $table->string('email', 150)->nullable()->unique();
            $table->text('alamat')->nullable();
            $table->string('foto_profil', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['email']);
            $table->dropColumn(['nama_lengkap', 'email', 'alamat', 'foto_profil']);
        });
    }
};
