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
        if (Schema::hasTable('jim_sports_variant_links')) {
            $this->completePartialTable();

            return;
        }

        Schema::create('jim_sports_variant_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('supplier_product_id');
            $table->string('supplier_variant_key');
            $table->foreignId('variant_id')->unique()
                ->constrained(config('lunar.database.table_prefix').'product_variants')
                ->cascadeOnDelete();
            $table->unique(['supplier_product_id', 'supplier_variant_key'], 'jim_sports_product_variant_unique');
        });
    }

    private function completePartialTable(): void
    {
        $tableName = 'jim_sports_variant_links';
        $columns = Schema::getColumns($tableName);
        $foreignKeys = Schema::getForeignKeys($tableName);
        $variantTable = config('lunar.database.table_prefix').'product_variants';

        if (array_column($columns, 'name') !== ['id', 'supplier_product_id', 'supplier_variant_key', 'variant_id']
            || ! $columns[0]['auto_increment']
            || $columns[0]['nullable'] || $columns[1]['nullable'] || $columns[2]['nullable'] || $columns[3]['nullable']
            || ! Schema::hasIndex($tableName, ['id'], 'primary')
            || count($foreignKeys) !== 1
            || $foreignKeys[0]['columns'] !== ['variant_id']
            || $foreignKeys[0]['foreign_table'] !== $variantTable
            || $foreignKeys[0]['foreign_columns'] !== ['id']
            || $foreignKeys[0]['on_delete'] !== 'cascade') {
            throw new RuntimeException('La tabla de Jim Sports tiene una estructura inesperada. Revísala antes de continuar.');
        }

        $driver = Schema::getConnection()->getDriverName();
        $typesAreValid = match ($driver) {
            'mysql', 'mariadb' => array_column($columns, 'type_name') === ['bigint', 'bigint', 'varchar', 'bigint']
                && str_contains($columns[0]['type'], 'unsigned')
                && str_contains($columns[1]['type'], 'unsigned')
                && $columns[2]['type'] === 'varchar(255)'
                && str_contains($columns[3]['type'], 'unsigned'),
            'sqlite' => array_column($columns, 'type_name') === ['integer', 'integer', 'varchar', 'integer'],
            default => false,
        };
        if (! $typesAreValid) {
            throw new RuntimeException('La tabla de Jim Sports tiene tipos de columna inesperados. Revísala antes de continuar.');
        }

        foreach (Schema::getIndexes($tableName) as $index) {
            if ($index['unique'] && ! $index['primary']
                && ! in_array($index['columns'], [['variant_id'], ['supplier_product_id', 'supplier_variant_key']], true)) {
                throw new RuntimeException('La tabla de Jim Sports tiene un índice único inesperado. Revísala antes de continuar.');
            }
        }

        $hasVariantIndex = Schema::hasIndex($tableName, ['variant_id'], 'unique');
        $hasSupplierIndex = Schema::hasIndex($tableName, ['supplier_product_id', 'supplier_variant_key'], 'unique');
        Schema::table($tableName, function (Blueprint $table) use ($hasVariantIndex, $hasSupplierIndex): void {
            if (! $hasVariantIndex) {
                $table->unique('variant_id', 'jim_sports_variant_unique');
            }
            if (! $hasSupplierIndex) {
                $table->unique(['supplier_product_id', 'supplier_variant_key'], 'jim_sports_product_variant_unique');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('jim_sports_variant_links');
    }
};
