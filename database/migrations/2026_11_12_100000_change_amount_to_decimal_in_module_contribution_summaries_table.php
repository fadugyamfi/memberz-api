<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * module_contribution_summaries.amount was a FLOAT/DOUBLE, which stores approximate values and
 * drifts when thousands of rows are summed. Change it to an exact DECIMAL(14,2).
 *
 * Only the `amount` column is touched (nullability and the 0.00 default are kept). Because MySQL
 * would silently round a value that has more than 2 decimals, up() refuses to run if any existing
 * row would change, so no data can be lost. Summaries are derived data, so if that guard ever
 * trips, fix the cause and run the summary rebuild instead of forcing the change.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A value changes under DECIMAL(14,2) only if it has sub-cent precision or is out of range.
        $unsafe = DB::table('module_contribution_summaries')
            ->whereRaw('ABS(amount - ROUND(amount, 2)) > 0.001 OR ABS(amount) >= 1000000000000')
            ->count();

        if ($unsafe > 0) {
            throw new RuntimeException(
                "{$unsafe} module_contribution_summaries rows would lose data as DECIMAL(14,2). "
                . 'Run the contribution summary rebuild (or inspect those rows) and retry.'
            );
        }

        DB::statement('ALTER TABLE module_contribution_summaries MODIFY amount DECIMAL(14,2) NULL DEFAULT 0.00');
    }

    public function down(): void
    {
        // The old column held at most 99,999,999.99; don't truncate larger values on rollback.
        $unsafe = DB::table('module_contribution_summaries')->whereRaw('ABS(amount) > 99999999.99')->count();

        if ($unsafe > 0) {
            throw new RuntimeException("{$unsafe} rows exceed the previous DOUBLE(10,2) range; refusing to roll back.");
        }

        DB::statement('ALTER TABLE module_contribution_summaries MODIFY amount DOUBLE(10,2) NULL DEFAULT 0.00');
    }
};
