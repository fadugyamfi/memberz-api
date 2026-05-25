<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RecreateExpensesTable extends Migration
{
    /**
     * Drop a foreign key only when it exists.
     *
     * @param string $table
     * @param string $foreignKey
     * @return void
     */
    private function dropForeignKeyIfExists(string $table, string $foreignKey): void
    {
        $constraint = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::raw('DATABASE()'))
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $foreignKey)
            ->where('CONSTRAINT_TYPE', 'FOREIGN KEY')
            ->exists();

        if ($constraint) {
            DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$foreignKey}`");
        }
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('module_contribution_expenses')) {
            foreach ([
                'module_contribution_expenses_ibfk_5',
                'module_contribution_expenses_ibfk_6',
                'module_contribution_expenses_ibfk_7',
                'module_contribution_expenses_ibfk_8',
                'module_contribution_expenses_ibfk_9',
            ] as $foreignKey) {
                $this->dropForeignKeyIfExists('module_contribution_expenses', $foreignKey);
            }
        }

        Schema::dropIfExists('module_contribution_expenses');
        Schema::dropIfExists('expenses');

        Schema::create('expenses', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('organisation_id')->unsigned()->default(0)->index('year');
            $table->integer('expense_type_id')->unsigned()->nullable()->index('organisation_contribution_type_id');
            $table->unsignedBigInteger('expense_request_id')->nullable()->index();
            $table->integer('organisation_member_id')->unsigned()->nullable()->index('member_id');
            $table->string('description', 150)->nullable()->default('Description of the payment if not member specific');
            $table->integer('account_id')->unsigned()->nullable()->default(1);
            $table->string('cheque_number', 11)->nullable()->default('');
            $table->enum('transaction_type', ['Credit', 'Debit'])->nullable()->default('Debit');
            $table->datetime('transaction_dt')->nullable()->index('transaction_dt');
            $table->decimal('amount', 10, 2)->nullable();
            $table->integer('currency_id')->nullable()->index('currency_id');
            $table->integer('organisation_file_import_id')->unsigned()->nullable()->index('organisation_file_import_id');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organisation_id', 'created_at', 'expense_type_id'], 'organisation_id_3');
            $table->index(['organisation_id', 'description'], 'organisation_id_2');
            $table->index(['organisation_id', 'cheque_number'], 'cheque_number');
        });

        DB::unprepared('ALTER TABLE `expenses` DROP PRIMARY KEY, ADD PRIMARY KEY (`id`, `organisation_id`)');

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreign('organisation_file_import_id', 'module_contribution_expenses_ibfk_5')
                ->references('id')
                ->on('organisation_file_imports')
                ->onUpdate('CASCADE')
                ->onDelete('SET NULL');
            $table->foreign('organisation_id', 'module_contribution_expenses_ibfk_6')
                ->references('id')
                ->on('organisations')
                ->onUpdate('CASCADE')
                ->onDelete('CASCADE');
            $table->foreign('expense_type_id', 'module_contribution_expenses_ibfk_7')
                ->references('id')
                ->on('expense_types')
                ->onUpdate('CASCADE')
                ->onDelete('RESTRICT');
            $table->foreign('currency_id', 'module_contribution_expenses_ibfk_9')
                ->references('id')
                ->on('currencies')
                ->onUpdate('CASCADE')
                ->onDelete('RESTRICT');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('expenses')) {
            foreach ([
                'module_contribution_expenses_ibfk_5',
                'module_contribution_expenses_ibfk_6',
                'module_contribution_expenses_ibfk_7',
                'module_contribution_expenses_ibfk_8',
                'module_contribution_expenses_ibfk_9',
            ] as $foreignKey) {
                $this->dropForeignKeyIfExists('expenses', $foreignKey);
            }
        }

        Schema::dropIfExists('expenses');

        Schema::create('module_contribution_expenses', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('organisation_id')->unsigned()->default(0)->index('year');
            $table->integer('expense_type_id')->unsigned()->nullable()->index('organisation_contribution_type_id');
            $table->unsignedBigInteger('expense_request_id')->nullable()->index();
            $table->integer('organisation_member_id')->unsigned()->nullable()->index('member_id');
            $table->string('description', 150)->nullable()->default('Description of the payment if not member specific');
            $table->integer('account_id')->unsigned()->nullable()->default(null);
            $table->string('cheque_number', 11)->nullable()->default(null);
            $table->enum('transaction_type', ['Credit', 'Debit'])->nullable()->default('Debit');
            $table->datetime('transaction_dt')->nullable()->index('transaction_dt');
            $table->decimal('amount', 10, 2)->nullable();
            $table->integer('currency_id')->index('currency_id');
            $table->integer('organisation_file_import_id')->unsigned()->nullable()->index('organisation_file_import_id');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organisation_id', 'created_at', 'expense_type_id'], 'organisation_id_3');
            $table->index(['organisation_id', 'description'], 'organisation_id_2');
            $table->index(['organisation_id', 'cheque_number'], 'cheque_number');
        });

        DB::unprepared('ALTER TABLE `module_contribution_expenses` DROP PRIMARY KEY, ADD PRIMARY KEY (`id`, `organisation_id`)');

        Schema::table('module_contribution_expenses', function (Blueprint $table) {
            $table->foreign('organisation_file_import_id', 'module_contribution_expenses_ibfk_5')
                ->references('id')
                ->on('organisation_file_imports')
                ->onUpdate('CASCADE')
                ->onDelete('SET NULL');
            $table->foreign('organisation_id', 'module_contribution_expenses_ibfk_6')
                ->references('id')
                ->on('organisations')
                ->onUpdate('CASCADE')
                ->onDelete('CASCADE');
            $table->foreign('expense_type_id', 'module_contribution_expenses_ibfk_7')
                ->references('id')
                ->on('expense_types')
                ->onUpdate('CASCADE')
                ->onDelete('RESTRICT');
            $table->foreign('currency_id', 'module_contribution_expenses_ibfk_9')
                ->references('id')
                ->on('currencies')
                ->onUpdate('CASCADE')
                ->onDelete('RESTRICT');
        });
    }
}
