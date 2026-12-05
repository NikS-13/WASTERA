<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'vendor_invoice_document_versions';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $table): void {
                $table->id();
                $table->foreignId('vendor_invoice_id')->constrained()->restrictOnDelete();
                $table->unsignedInteger('version');
                $table->string('original_name', 255);
                $table->string('storage_path', 512);
                $table->string('mime_type', 127);
                $table->unsignedBigInteger('file_size');
                $table->char('sha256', 64);
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        } elseif (! Schema::hasColumns(self::TABLE, [
            'id',
            'vendor_invoice_id',
            'version',
            'original_name',
            'storage_path',
            'mime_type',
            'file_size',
            'sha256',
            'uploaded_by',
            'created_at',
            'updated_at',
        ])) {
            throw new \RuntimeException(
                'The vendor invoice document versions table is incomplete; migration stopped without changing existing data.',
            );
        }

        $indexes = Schema::getIndexes(self::TABLE);
        $foreignKeys = Schema::getForeignKeys(self::TABLE);

        Schema::table(self::TABLE, function (Blueprint $table) use ($indexes, $foreignKeys): void {
            if (! $this->hasUniqueIndex($indexes, ['storage_path'])) {
                $table->unique('storage_path', 'vendor_inv_ver_path_unique');
            }

            if (! $this->hasUniqueIndex($indexes, ['vendor_invoice_id', 'version'])) {
                $table->unique(['vendor_invoice_id', 'version'], 'vendor_inv_ver_unique');
            }

            if (! $this->hasForeignKey($foreignKeys, 'vendor_invoice_id', 'vendor_invoices')) {
                $table->foreign('vendor_invoice_id')
                    ->references('id')
                    ->on('vendor_invoices')
                    ->restrictOnDelete();
            }

            if (! $this->hasForeignKey($foreignKeys, 'uploaded_by', 'users')) {
                $table->foreign('uploaded_by')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            }
        });
    }

    /**
     * @param  list<array{name: string, columns: list<string>, type: string, unique: bool, primary: bool}>  $indexes
     * @param  list<string>  $columns
     */
    private function hasUniqueIndex(array $indexes, array $columns): bool
    {
        foreach ($indexes as $index) {
            if ($index['unique'] && $index['columns'] === $columns) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{name: string|null, columns: list<string>, foreign_schema: string|null, foreign_table: string, foreign_columns: list<string>, on_update: string|null, on_delete: string|null}>  $foreignKeys
     */
    private function hasForeignKey(array $foreignKeys, string $column, string $referencedTable): bool
    {
        foreach ($foreignKeys as $foreignKey) {
            if ($foreignKey['columns'] === [$column]
                && $foreignKey['foreign_table'] === $referencedTable
                && $foreignKey['foreign_columns'] === ['id']) {
                return true;
            }
        }

        return false;
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
