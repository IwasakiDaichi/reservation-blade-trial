<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Student reservations go to the dean of their department first (status "awaiting_dean").
     * These columns record which dean decided and when.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('dean_reviewed_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('dean_reviewed_at')->nullable()->after('dean_reviewed_by');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dean_reviewed_by');
            $table->dropColumn('dean_reviewed_at');
        });
    }
};
