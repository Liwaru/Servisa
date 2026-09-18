<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifikasi', function (Blueprint $table) {
            $table->id('id_notifikasi');
            $table->foreignId('id_user')->constrained('users', 'id_user')->cascadeOnDelete();
            $table->string('event_key')->unique();
            $table->string('judul');
            $table->text('pesan');
            $table->string('tipe', 50);
            $table->string('url');
            $table->timestamp('dibaca_at')->nullable();
            $table->timestamps();
            $table->index(['id_user', 'dibaca_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi');
    }
};
