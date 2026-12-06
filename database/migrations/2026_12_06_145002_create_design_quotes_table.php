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
        Schema::create('design_quotes', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->foreignId('product_id')->nullable()->constrained(config('lunar.database.table_prefix').'products')->nullOnDelete();
            $table->foreignId('channel_id')->constrained(config('lunar.database.table_prefix').'channels');
            $table->foreignId('order_id')->nullable()->unique()->constrained(config('lunar.database.table_prefix').'orders')->restrictOnDelete();
            $table->string('product_name');
            $table->string('name');
            $table->string('email');
            $table->string('phone', 50);
            $table->text('description');
            $table->json('garments');
            $table->json('images');
            $table->string('status')->default('requested')->index();
            $table->unsignedInteger('total_amount')->nullable();
            $table->unsignedInteger('vat_basis_points')->nullable();
            $table->text('message')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamp('offered_at')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('design_quotes');
    }
};
