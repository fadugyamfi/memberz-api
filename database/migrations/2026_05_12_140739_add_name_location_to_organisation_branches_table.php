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
        Schema::table('organisation_branches', function (Blueprint $table) {
            $table->string('name', 191)->index()->nullable()->after('branch_organisation_id');
            $table->string('location', 255)->index()->nullable()->after('name');
        });

        // fill name and location with branch organisation's name and location
        $branches = DB::table('organisation_branches')->get();
        foreach ($branches as $branch) {
            $branchOrganisation = DB::table('organisations')->where('id', $branch->branch_organisation_id)->first();
            if ($branchOrganisation) {
                DB::table('organisation_branches')->where('id', $branch->id)->update([
                    'name' => $branchOrganisation->name,
                    'location' => $branchOrganisation->address,
                ]); 
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('organisation_branches', function (Blueprint $table) {
            $table->dropColumn(['name', 'location']);
        });
    }
};
