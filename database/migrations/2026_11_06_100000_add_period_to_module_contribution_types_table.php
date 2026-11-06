<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('module_contribution_types', function (Blueprint $table) {
            $table->enum('period', ['Weekly', 'Monthly', 'Quarterly', 'Yearly'])
                ->default('Monthly')->after('fix_amount_per_period');
        });
    }

    public function down(): void
    {
        Schema::table('module_contribution_types', fn (Blueprint $table) => $table->dropColumn('period'));
    }
};
