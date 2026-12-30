<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * presence_status: the status a user picks (available / away / busy), shown to others in the
 * messenger. Not the older active_status column, which is an automatic online flag.
 * ui_preferences: the user's own appearance choices (theme, accent colour, sidebar style,
 * notification position). Both nullable: null means the default (available, company brand settings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'presence_status')) {
                $table->string('presence_status', 20)->nullable();
            }
            if (!Schema::hasColumn('users', 'ui_preferences')) {
                $table->json('ui_preferences')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['presence_status', 'ui_preferences']);
        });
    }
};
