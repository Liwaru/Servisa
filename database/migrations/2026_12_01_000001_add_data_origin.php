<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['users', 'servis'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('data_origin', 24)->default('unknown')->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['servis', 'users'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('data_origin'));
        }
    }
};
