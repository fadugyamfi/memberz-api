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
        Schema::table('organisation_events', function (Blueprint $table) {
            $table->json('metadata')->nullable()->after('organisation_event_interested_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('organisation_events', function (Blueprint $table) {
            $table->dropColumn('metadata');
        });
    }
};
