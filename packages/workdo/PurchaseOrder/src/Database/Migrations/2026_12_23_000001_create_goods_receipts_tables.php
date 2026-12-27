<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Goods receipts (Shakir Part C, stage 1): what arrived against the lines of an issued purchase order,
 * and returns of what arrived. Stage 1 records quantities only: no stock movement, no journal.
 * Rollback: drop both tables, the purchase_orders.receipt_status column and the permissions.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-goods-receipts' => 'Manage Goods Receipts',
        'manage-any-goods-receipts' => 'Manage Any Goods Receipts',
        'create-goods-receipts' => 'Create Goods Receipts',
        'receive-goods-receipts' => 'Receive Goods Receipts',
        'return-goods-receipts' => 'Return Goods Receipts',
        'cancel-goods-receipts' => 'Cancel Goods Receipts',
        'delete-goods-receipts' => 'Delete Goods Receipts',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('goods_receipts')) {
            Schema::create('goods_receipts', function (Blueprint $table) {
                $table->id();
                $table->string('receipt_number');
                $table->string('type')->default('receipt'); // receipt | return
                $table->foreignId('purchase_order_id')->constrained('purchase_orders');
                $table->foreignId('return_of_id')->nullable()->constrained('goods_receipts');
                $table->foreignId('vendor_id')->constrained('users');
                $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
                $table->date('receipt_date');
                $table->string('status')->default('draft'); // draft | received | cancelled
                $table->string('vendor_reference')->nullable(); // delivery note number
                $table->text('notes')->nullable();
                $table->string('request_token', 64)->nullable(); // one save per form, against double submits
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('received_at')->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->text('cancel_reason')->nullable();
                $table->foreignId('creator_id')->constrained('users');
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->unique(['created_by', 'receipt_number']);
                $table->unique(['created_by', 'request_token']);
                $table->index(['created_by', 'status', 'type']);
                $table->index(['purchase_order_id', 'status']);
            });
        }

        if (!Schema::hasTable('goods_receipt_items')) {
            Schema::create('goods_receipt_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
                $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items');
                $table->foreignId('return_of_item_id')->nullable()->constrained('goods_receipt_items');
                $table->unsignedBigInteger('product_id')->nullable();
                $table->string('item_name');
                $table->string('unit')->nullable();
                $table->decimal('quantity', 18, 4); // always positive; the receipt type gives the direction
                $table->decimal('unit_price', 18, 4)->default(0); // the order price at the time, for later valuation
                $table->timestamps();
                $table->index('purchase_order_item_id');
            });
        }

        if (!Schema::hasColumn('purchase_orders', 'receipt_status')) {
            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->string('receipt_status')->default('not_received')->after('billing_status');
            });
        }

        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['module' => 'goods-receipts', 'label' => $label, 'add_on' => 'PurchaseOrder']
            );
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        if (Schema::hasColumn('purchase_orders', 'receipt_status')) {
            Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn('receipt_status'));
        }
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
    }
};
