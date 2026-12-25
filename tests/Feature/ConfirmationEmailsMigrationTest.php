<?php

namespace Tests\Feature;

use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ConfirmationEmailsMigrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const MIGRATION = '2026_12_24_111205_create_customer_confirmation_emails_table';

    public function test_migration_recovers_missing_index_without_losing_existing_confirmations(): void
    {
        DB::table('customer_confirmation_emails')->insert([
            'type' => 'order', 'attempts' => 1,
        ]);
        Schema::table('customer_confirmation_emails', function (Blueprint $table): void {
            $table->dropIndex('confirmation_emails_pending_idx');
        });
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();

        $this->artisan('migrate', [
            '--path' => 'database/migrations/'.self::MIGRATION.'.php',
            '--force' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas('customer_confirmation_emails', ['type' => 'order', 'attempts' => 1]);
        $this->assertTrue(Schema::hasIndex('customer_confirmation_emails', ['sent_at', 'cancelled_at', 'next_attempt_at']));
        $this->assertDatabaseHas('migrations', ['migration' => self::MIGRATION]);
    }

    public function test_migration_rejects_an_unexpected_existing_table_without_removing_it(): void
    {
        $this->assertDatabaseCount('customer_confirmation_emails', 0);
        Schema::drop('customer_confirmation_emails');
        Schema::create('customer_confirmation_emails', function (Blueprint $table): void {
            $table->id();
            $table->string('other_data');
        });
        DB::table('customer_confirmation_emails')->insert(['other_data' => 'preserve']);

        try {
            (require database_path('migrations/'.self::MIGRATION.'.php'))->up();
            $this->fail('La migración debe rechazar una tabla incompatible.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('no tiene la estructura esperada', $exception->getMessage());
        }

        $this->assertDatabaseHas('customer_confirmation_emails', ['other_data' => 'preserve']);
    }

    public function test_mysql_migration_identifiers_fit_the_64_byte_limit(): void
    {
        $schema = Schema::getFacadeRoot();
        $connection = new MySqlConnection(fn () => throw new RuntimeException('Unexpected database connection.'));
        Schema::swap($connection->getSchemaBuilder());

        try {
            $queries = $connection->pretend(
                fn () => (require database_path('migrations/'.self::MIGRATION.'.php'))->up()
            );
        } finally {
            Schema::swap($schema);
        }

        $sql = implode("\n", array_column($queries, 'query'));
        preg_match_all('/(?:constraint|unique|index) `([^`]+)`/i', $sql, $matches);
        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $identifier) {
            $this->assertLessThanOrEqual(64, strlen($identifier), $identifier);
        }
    }
}
