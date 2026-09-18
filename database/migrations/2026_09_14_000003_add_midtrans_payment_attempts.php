<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            // Widen enums without removing existing values or changing the service unique key.
            $table->string('metode', 40)->change();
            $table->string('payment_channel', 80)->nullable()->change();
            $table->string('midtrans_order_id')->nullable()->unique();
            $table->string('midtrans_transaction_id')->nullable();
            $table->string('midtrans_payment_type', 80)->nullable();
            $table->string('midtrans_transaction_status', 40)->nullable();
            $table->timestamp('verified_at')->nullable();
        });
        Schema::create('midtrans_payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_pembayaran')->constrained('pembayaran', 'id_pembayaran')->cascadeOnDelete();
            $table->string('midtrans_order_id')->unique();
            $table->decimal('jumlah', 12, 2);
            $table->string('creation_state', 20)->default('creating');
            $table->string('status', 20)->default('menunggu');
            $table->text('snap_token')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('payment_type', 80)->nullable();
            $table->string('transaction_status', 40)->nullable();
            $table->string('fraud_status', 40)->nullable();
            $table->string('status_code', 10)->nullable();
            $table->json('response')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['id_pembayaran', 'id']);
        });
    }

    public function down(): void
    {
        // Historical attempts must be exported before a deliberate rollback.
        Schema::dropIfExists('midtrans_payment_attempts');
        Schema::table('pembayaran', function (Blueprint $table) {
            $table->dropUnique(['midtrans_order_id']);
            $table->dropColumn(['midtrans_order_id', 'midtrans_transaction_id', 'midtrans_payment_type', 'midtrans_transaction_status', 'verified_at']);
        });
        // Keep widened strings: narrowing would corrupt newer gateway channels.
    }
};
