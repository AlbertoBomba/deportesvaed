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
            $table->string('payment_method')->nullable();
            $table->json('payment_address')->nullable();
            $table->timestamp('payment_deadline')->nullable()->index();
            $table->text('payment_review_reason')->nullable();
            $table->timestamp('payment_review_notified_at')->nullable();
        });

        Schema::create('manual_quote_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_quote_id')->constrained('design_quotes')->restrictOnDelete();
            $table->string('participant');
            $table->unsignedInteger('amount');
            $table->string('paid_method')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('manual_quote_payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manual_quote_share_id')->constrained('manual_quote_shares')->restrictOnDelete();
            $table->uuid('request_key')->unique();
            $table->timestamp('expires_at');
            $table->string('stripe_session_id')->nullable()->unique();
            $table->text('stripe_url')->nullable();
            $table->string('stripe_payment_intent')->nullable()->unique();
            $table->string('stripe_event_id')->nullable();
            $table->string('status')->default('creating');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('manual_quote_payment_attempts');
        Schema::dropIfExists('manual_quote_shares');
        Schema::table('design_quotes', function (Blueprint $table) {
            $table->dropColumn([
                'payment_method', 'payment_address', 'payment_deadline',
                'payment_review_reason', 'payment_review_notified_at',
            ]);
        });
    }
};
