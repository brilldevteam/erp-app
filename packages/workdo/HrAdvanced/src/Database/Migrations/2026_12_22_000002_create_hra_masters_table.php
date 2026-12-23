<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_masters')) {
            Schema::create('hra_masters', function (Blueprint $table) {
                $table->id();
                // work_location | job_title | id_profession | grade | nationality | airport
                $table->string('type', 30);
                $table->string('name_en');
                $table->string('name_ar')->nullable();
                $table->string('code', 30)->nullable();
                // Only used by work_location. Set null (not restrict) so deleting a company never trips on this FK;
                // the controller refuses to delete an establishment that still has locations.
                $table->foreignId('establishment_id')->nullable()->constrained('hra_establishments')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['created_by', 'type', 'code'], 'hra_masters_company_type_code_unique');
                $table->index(['created_by', 'type'], 'hra_masters_company_type_idx');
                $table->unique(['created_by', 'type', 'name_en'], 'hra_masters_company_type_name_unique');
            });
            // Fixed value sets are also enforced by the database (MySQL 8.0.16+). Form Requests validate them first.
            if (in_array(\Illuminate\Support\Facades\DB::getDriverName(), ['mysql'], true)) {
                \Illuminate\Support\Facades\DB::statement("ALTER TABLE hra_masters ADD CONSTRAINT hra_masters_type_chk CHECK (type IN ('work_location','job_title','id_profession','grade','nationality','airport'))");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_masters');
    }
};
