<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2 D4d (PROVISIONAL): default IFRS mapping rules. A rule maps every account of a category and/or
 * an account-code prefix to a statement line; an account's manual mapping always wins over a rule. Rules never
 * write manual mappings. Additive: nothing existing changes, and nothing is switched on.
 */
return new class extends Migration
{
    private const COLUMNS = ['id', 'category', 'code_prefix', 'ifrs_line_id', 'priority', 'creator_id', 'created_by', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('ifrs_mapping_rules')) {
            // Rerun only when the table is exactly what this migration creates.
            $columns = Schema::getColumnListing('ifrs_mapping_rules');
            sort($columns);
            $expected = self::COLUMNS;
            sort($expected);
            if ($columns !== $expected) {
                throw new RuntimeException('ifrs_mapping_rules exists with unexpected columns: '.implode(', ', $columns));
            }

            return;
        }
        Schema::create('ifrs_mapping_rules', function (Blueprint $table) {
            $table->id();
            $table->string('category', 20)->nullable();      // assets, liabilities, equity, revenue, expenses; null = any suiting the line
            $table->string('code_prefix', 30)->nullable();   // matched against the account code as written, not as a number
            $table->foreignId('ifrs_line_id')->constrained('ifrs_lines')->restrictOnDelete();
            $table->unsignedInteger('priority')->default(100); // lower runs first
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $table->index(['created_by', 'priority']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('ifrs_mapping_rules') && DB::table('ifrs_mapping_rules')->exists()) {
            throw new RuntimeException('ifrs_mapping_rules has rules. Remove them on the IFRS mapping page before rolling back.');
        }
        Schema::dropIfExists('ifrs_mapping_rules');
    }
};
