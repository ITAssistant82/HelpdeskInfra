<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_categories', function (Blueprint $table) {
            $table->boolean('it_only')->default(false)->after('is_active');
        });

        DB::table('ticket_categories')
            ->whereIn('type', DB::table('ticket_types')->select('name')->where('it_only', true))
            ->update(['it_only' => true]);
    }

    public function down(): void
    {
        Schema::table('ticket_categories', function (Blueprint $table) {
            $table->dropColumn('it_only');
        });
    }
};
