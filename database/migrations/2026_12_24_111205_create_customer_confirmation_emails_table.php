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
        if (Schema::hasTable('customer_confirmation_emails')) {
            $columns = [
                'id', 'order_id', 'design_quote_id', 'type', 'next_attempt_at',
                'sent_at', 'cancelled_at', 'attempts', 'created_at', 'updated_at',
            ];
            $foreignKeys = collect(Schema::getForeignKeys('customer_confirmation_emails'));
            $hasExpectedForeignKeys = collect([
                'order_id' => 'lunar_orders',
                'design_quote_id' => 'design_quotes',
            ])->every(fn (string $table, string $column): bool => $foreignKeys->contains(
                fn (array $key): bool => $key['columns'] === [$column]
                    && $key['foreign_table'] === $table
                    && $key['foreign_columns'] === ['id']
                    && $key['on_delete'] === 'cascade'
            ));

            if (! Schema::hasColumns('customer_confirmation_emails', $columns)
                || ! Schema::hasIndex('customer_confirmation_emails', ['id'], 'primary')
                || ! Schema::hasIndex('customer_confirmation_emails', ['order_id', 'type'], 'unique')
                || ! Schema::hasIndex('customer_confirmation_emails', ['design_quote_id', 'type'], 'unique')
                || ! $hasExpectedForeignKeys) {
                throw new RuntimeException('La tabla customer_confirmation_emails existente no tiene la estructura esperada. Revísala antes de continuar.');
            }

            if (! Schema::hasIndex('customer_confirmation_emails', ['sent_at', 'cancelled_at', 'next_attempt_at'])) {
                Schema::table('customer_confirmation_emails', function (Blueprint $table) {
                    $table->index(['sent_at', 'cancelled_at', 'next_attempt_at'], 'confirmation_emails_pending_idx');
                });
            }

            return;
        }

        Schema::create('customer_confirmation_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained('lunar_orders')->cascadeOnDelete();
            $table->foreignId('design_quote_id')->nullable()->constrained('design_quotes')->cascadeOnDelete();
            $table->string('type');
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();
            $table->unique(['order_id', 'type']);
            $table->unique(['design_quote_id', 'type']);
            $table->index(['sent_at', 'cancelled_at', 'next_attempt_at'], 'confirmation_emails_pending_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_confirmation_emails');
    }
};
