<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('detail_alamat', 500)->nullable();
        });
        Schema::table('servis', fn (Blueprint $table) => $table->decimal('jarak_km', 8, 2)->nullable());
    }

    public function down(): void
    {
        Schema::table('servis', fn (Blueprint $table) => $table->dropColumn('jarak_km'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['latitude', 'longitude', 'detail_alamat']));
    }
};
