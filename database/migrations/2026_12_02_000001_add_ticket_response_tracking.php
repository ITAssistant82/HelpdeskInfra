<?php

use App\Services\TicketResponseTracker;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('first_assigned_at')->nullable();
            $table->timestamp('first_public_reply_at')->nullable();
        });

        TicketResponseTracker::backfillLegacyTickets();
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['first_assigned_at', 'first_public_reply_at']);
        });
    }
};
