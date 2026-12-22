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
        Schema::table('design_quotes', function (Blueprint $table) {
            $table->string('origin')->default('design');
            $table->unsignedInteger('shipping_amount')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('design_quotes', function (Blueprint $table) {
            $table->dropColumn(['origin', 'shipping_amount']);
        });
    }
};
