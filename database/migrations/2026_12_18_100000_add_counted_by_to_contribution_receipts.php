<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('module_contribution_receipts', function (Blueprint $table) {
            $table->string('counted_by', 255)->nullable()->after('receipt_dt');
        });

        Schema::table('module_contribution_receipt_settings', function (Blueprint $table) {
            $table->boolean('require_counted_by')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('module_contribution_receipts', fn (Blueprint $table) => $table->dropColumn('counted_by'));
        Schema::table('module_contribution_receipt_settings', fn (Blueprint $table) => $table->dropColumn('require_counted_by'));
    }
};
