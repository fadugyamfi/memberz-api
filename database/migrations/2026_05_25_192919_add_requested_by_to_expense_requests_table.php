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
        Schema::table('expense_requests', function (Blueprint $table) {
            // name of person requesting the expense, if not a member or to provide additional context
            $table->string('requested_by', 150)->nullable()->after('amount');

            // name of person approving the expense, if not a member/admin or to provide additional context
            $table->string('approved_by', 150)->nullable()->after('requested_by_id');

            $table->datetime('rejected_at')->nullable()->after('approved_at');
            $table->text('notes')->nullable()->after('rejected_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('expense_requests', function (Blueprint $table) {
            $table->dropColumn('requested_by');
            $table->dropColumn('approved_by');
            $table->dropColumn('rejected_at');
            $table->dropColumn('notes');
        });
    }
};
