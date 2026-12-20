<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bl_stock_transfers_t', function (Blueprint $table) {
            $table->decimal('source_unit_cost', 15, 2)->nullable()->after('quantity');
            $table->decimal('target_unit_cost', 15, 2)->nullable()->after('source_unit_cost');
            $table->decimal('variance_value', 15, 2)->nullable()->after('target_unit_cost');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bl_stock_transfers_t', function (Blueprint $table) {
            $table->dropColumn(['source_unit_cost', 'target_unit_cost', 'variance_value']);
        });
    }
};
