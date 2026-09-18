<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('detail_servis', function (Blueprint $table) {
            // Existing historical lines did not reserve stock through this workflow.
            $table->unsignedInteger('stok_dikurangi')->default(0);
            $table->string('nama_sparepart_snapshot', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('detail_servis', fn (Blueprint $table) => $table->dropColumn(['stok_dikurangi', 'nama_sparepart_snapshot']));
    }
};
