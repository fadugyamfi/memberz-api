<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RecreateExpenseTypesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('module_contribution_expenses')) {
            try {
                Schema::table('module_contribution_expenses', function (Blueprint $table) {
                    $table->dropForeign('module_contribution_expenses_ibfk_7');
                });
            } catch (\Throwable $e) {
                // Ignore if the foreign key does not exist in the target database.
            }
        }

        Schema::dropIfExists('module_contribution_expense_types');
        Schema::dropIfExists('expense_types');

        Schema::create('expense_types', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('organisation_id')->unsigned()->default(0)->index('organisation_id');
            $table->string('name', 50)->nullable();
            $table->string('description', 200)->nullable();
            $table->enum('member_required', ['Required', 'Not Required'])->nullable()->default('Required');
            $table->timestamps();
            $table->softDeletes();
        });

        DB::unprepared('ALTER TABLE `expense_types` DROP PRIMARY KEY, ADD PRIMARY KEY (`id`, `organisation_id`)');

        if (Schema::hasTable('module_contribution_expenses')) {
            Schema::table('module_contribution_expenses', function (Blueprint $table) {
                $table->foreign('expense_type_id', 'module_contribution_expenses_ibfk_7')
                    ->references('id')
                    ->on('expense_types')
                    ->onUpdate('CASCADE')
                    ->onDelete('RESTRICT');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('module_contribution_expenses')) {
            try {
                Schema::table('module_contribution_expenses', function (Blueprint $table) {
                    $table->dropForeign('module_contribution_expenses_ibfk_7');
                });
            } catch (\Throwable $e) {
                // Ignore if the foreign key does not exist in the target database.
            }
        }

        Schema::dropIfExists('expense_types');

        Schema::create('module_contribution_expense_types', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('organisation_id')->unsigned()->default(0)->index('organisation_id');
            $table->string('name', 50)->nullable();
            $table->string('description', 200)->nullable();
            $table->enum('member_required', ['Required', 'Not Required'])->nullable()->default('Required');
            $table->boolean('active')->nullable()->default(1);
        });

        DB::unprepared('ALTER TABLE `module_contribution_expense_types` DROP PRIMARY KEY, ADD PRIMARY KEY (`id`, `organisation_id`)');

        if (Schema::hasTable('module_contribution_expenses')) {
            Schema::table('module_contribution_expenses', function (Blueprint $table) {
                $table->foreign('expense_type_id', 'module_contribution_expenses_ibfk_7')
                    ->references('id')
                    ->on('module_contribution_expense_types')
                    ->onUpdate('CASCADE')
                    ->onDelete('RESTRICT');
            });
        }
    }
}
