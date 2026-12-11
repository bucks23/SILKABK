<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            // Bukti pembayaran yang diunggah orang tua setelah mendaftar
            $table->string('payment_proof_path')->nullable()->after('notes');
            $table->string('payment_sender_name', 100)->nullable()->after('payment_proof_path');
            $table->decimal('payment_amount', 12, 2)->nullable()->after('payment_sender_name');
            $table->timestamp('payment_proof_uploaded_at')->nullable()->after('payment_amount');
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropColumn([
                'payment_proof_path',
                'payment_sender_name',
                'payment_amount',
                'payment_proof_uploaded_at',
            ]);
        });
    }
};
