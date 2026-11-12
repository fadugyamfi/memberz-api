<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_accounts', function (Blueprint $table) {
            $table->tinyInteger('is_system_admin')->default(0)->after('email_2fa');
        });
    }

    public function down(): void
    {
        Schema::table('member_accounts', fn (Blueprint $table) => $table->dropColumn('is_system_admin'));
    }
};
