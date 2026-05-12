<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('organisation_branch_contacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('organisation_id')->index();
            $table->unsignedInteger('organisation_branch_id')->index();
            $table->unsignedInteger('member_id')->nullable()->index();
            $table->boolean('is_primary')->default(false);
            $table->string('name', 191)->index();
            $table->string('phone', 50)->index()->nullable();
            $table->string('email', 191)->index()->nullable();
            $table->string('role', 100)->index()->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $insertBranchContact = function(object $branch, object $member, bool $isPrimary = false) {
            DB::table('organisation_branch_contacts')->insert([
                'organisation_id' => $branch->organisation_id,
                'organisation_branch_id' => $branch->id,
                'member_id' => $member->id,
                'is_primary' => $isPrimary,
                'name' => Str::title(($member->title ? $member->title . ' ' : '') . $member->first_name . ' ' . $member->last_name),
                'phone' => $member->mobile_number,
                'email' => $member->email,
                'role' => $isPrimary ? 'Primary Contact' : 'Secondary Contact',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };

        // seed data from existing organisation branches
        $branches = DB::table('organisation_branches')->get();
        foreach ($branches as $branch) {
            if ($branch->primary_member_id) {
                $primaryMember = DB::table('members')->where('id', $branch->primary_member_id)->first();
                if( $primaryMember ) {
                    $insertBranchContact($branch, $primaryMember, true);
                }
            }

            if($branch->secondary_member_id) {
                $secondaryMember = DB::table('members')->where('id', $branch->secondary_member_id)->first();
                if( $secondaryMember ) {
                    $insertBranchContact($branch, $secondaryMember, false);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('organisation_branch_contacts');
    }
};
