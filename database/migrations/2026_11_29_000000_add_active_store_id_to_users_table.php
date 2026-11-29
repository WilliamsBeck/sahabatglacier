<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PBI-026 — toko aktif disimpan di AKUN (bukan localStorage browser), supaya tetap
 * teringat saat pindah halaman, setelah login ulang, dan di perangkat lain.
 * NULL = "Semua Toko". Toko dihapus → kembali ke Semua Toko.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('active_store_id')->nullable()->after('role')
                  ->constrained('stores')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_store_id');
        });
    }
};
