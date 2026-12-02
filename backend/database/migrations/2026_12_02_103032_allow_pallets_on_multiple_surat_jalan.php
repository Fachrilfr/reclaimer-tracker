<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat_jalan_pallets', function (Blueprint $table) {
            // MySQL memerlukan indeks pallet_id untuk foreign key selama penggantian.
            $table->index('pallet_id');
            $table->dropUnique(['pallet_id']);
        });
    }

    public function down(): void
    {
        Schema::table('surat_jalan_pallets', function (Blueprint $table) {
            $table->unique('pallet_id');
            $table->dropIndex(['pallet_id']);
        });
    }
};
