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
        Schema::create('variant_purchase_costs', function (Blueprint $table) {
            $table->foreignId('variant_id')->primary()
                ->constrained(config('lunar.database.table_prefix').'product_variants')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('cost');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('variant_purchase_costs');
    }
};
