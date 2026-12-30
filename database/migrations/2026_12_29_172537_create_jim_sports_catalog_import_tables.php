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
        Schema::create('jim_sports_catalog_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->char('key_fingerprint', 64);
            $table->timestamp('initial_completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('jim_sports_catalog_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('supplier_product_id')->primary();
            $table->boolean('initial');
            $table->string('status', 16);
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at'], 'jim_catalog_pending_index');
        });
        Schema::create('jim_sports_catalog_alerts', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->timestamp('panel_sent_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('next_email_attempt_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('jim_sports_catalog_alerts');
        Schema::dropIfExists('jim_sports_catalog_items');
        Schema::dropIfExists('jim_sports_catalog_state');
    }
};
