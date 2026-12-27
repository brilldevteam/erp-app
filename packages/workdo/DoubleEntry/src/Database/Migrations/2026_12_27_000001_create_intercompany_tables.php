<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2 E2a (PROVISIONAL, Shakir #9): intercompany tagging and confirmed document links (plan 14.8).
 * - customers / vendors.group_company_id: the contact that stands for another group company (data only).
 * - sales_invoices, purchase_invoices, credit_notes, debit_notes.counterparty_company_id: the contact's tag snapshotted
 *   when the document is posted or approved, so a later contact edit does not reclassify it.
 * - journal_entry_items.counterparty_company_id: a manual line on an account flagged chart_of_accounts.is_intercompany.
 * - intercompany_document_links: a confirmed pair of documents (home and member); one active link per document.
 * Additive and nullable; existing rows are untouched. Rerunnable only when an existing column or table has exactly the
 * expected shape. The down step refuses while any tag, flag or link exists.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'customers' => 'group_company_id',
        'vendors' => 'group_company_id',
        'sales_invoices' => 'counterparty_company_id',
        'purchase_invoices' => 'counterparty_company_id',
        'credit_notes' => 'counterparty_company_id',
        'debit_notes' => 'counterparty_company_id',
        'journal_entry_items' => 'counterparty_company_id',
    ];

    private const LINKS = ['id', 'created_by', 'home_type', 'home_id', 'member_company_id', 'member_type', 'member_id', 'currency_code', 'home_amount',
        'member_amount', 'status', 'active', 'confirmed_by', 'cancelled_by', 'cancelled_at', 'cancel_reason', 'created_at', 'updated_at'];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            MigrationGuard::requireTable($table);
            if (MigrationGuard::expectColumn($table, $column, 'bigint unsigned YES -')) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($column, $table) {
                $t->unsignedBigInteger($column)->nullable();
                $t->index($column, $table.'_'.$column.'_idx');
            });
        }

        if (!MigrationGuard::expectColumn('chart_of_accounts', 'is_intercompany', 'tinyint(1) NO 0')) {
            Schema::table('chart_of_accounts', fn (Blueprint $t) => $t->boolean('is_intercompany')->default(false));
        }

        if (Schema::hasTable('intercompany_document_links')) {
            $columns = Schema::getColumnListing('intercompany_document_links');
            $expected = self::LINKS;
            sort($columns);
            sort($expected);
            if ($columns !== $expected) {
                throw new RuntimeException('intercompany_document_links exists with unexpected columns: '.implode(', ', $columns));
            }

            return;
        }
        Schema::create('intercompany_document_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');               // the home company
            $table->string('home_type', 30);                        // sales_invoice, purchase_invoice, credit_note, debit_note
            $table->unsignedBigInteger('home_id');
            $table->unsignedBigInteger('member_company_id');
            $table->string('member_type', 30);
            $table->unsignedBigInteger('member_id');
            $table->string('currency_code', 10)->nullable();
            $table->decimal('home_amount', 15, 2);
            $table->decimal('member_amount', 15, 2);
            $table->string('status', 20)->default('confirmed');     // confirmed, cancelled
            $table->boolean('active')->nullable();                  // true while confirmed; null after cancel
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['created_by', 'home_type', 'home_id', 'active'], 'ic_links_home_unique');
            $table->unique(['created_by', 'member_company_id', 'member_type', 'member_id', 'active'], 'ic_links_member_unique');
            $table->index(['created_by', 'member_company_id', 'status'], 'ic_links_pair_idx');
        });
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (Schema::hasColumn($table, $column) && DB::table($table)->whereNotNull($column)->exists()) {
                throw new RuntimeException("$table.$column is in use. Remove the intercompany tags first; do not roll back.");
            }
        }
        if (Schema::hasColumn('chart_of_accounts', 'is_intercompany') && DB::table('chart_of_accounts')->where('is_intercompany', true)->exists()) {
            throw new RuntimeException('Some accounts are flagged as intercompany accounts. Clear the flags first; do not roll back.');
        }
        if (Schema::hasTable('intercompany_document_links') && DB::table('intercompany_document_links')->exists()) {
            throw new RuntimeException('Intercompany document links exist; do not roll back.');
        }
        Schema::dropIfExists('intercompany_document_links');
        foreach (self::COLUMNS as $table => $column) {
            if (Schema::hasColumn($table, $column)) {
                Schema::table($table, function (Blueprint $t) use ($table, $column) {
                    $t->dropIndex($table.'_'.$column.'_idx');
                    $t->dropColumn($column);
                });
            }
        }
        if (Schema::hasColumn('chart_of_accounts', 'is_intercompany')) {
            Schema::table('chart_of_accounts', fn (Blueprint $t) => $t->dropColumn('is_intercompany'));
        }
    }
};
