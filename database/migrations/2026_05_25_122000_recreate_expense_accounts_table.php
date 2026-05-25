<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RecreateExpenseAccountsTable extends Migration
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
        if (Schema::hasTable('module_contribution_account_balances')) {
            foreach ([
                'module_contribution_account_balances_ibfk_1',
                'module_contribution_account_balances_ibfk_2',
                'module_contribution_account_balances_ibfk_3',
            ] as $foreignKey) {
                $this->dropForeignKeyIfExists('module_contribution_account_balances', $foreignKey);
            }
        }

        if (Schema::hasTable('module_contribution_accounts')) {
            foreach ([
                'module_contribution_accounts_ibfk_1',
                'module_contribution_accounts_ibfk_2',
                'module_contribution_accounts_ibfk_3',
            ] as $foreignKey) {
                $this->dropForeignKeyIfExists('module_contribution_accounts', $foreignKey);
            }
        }

        Schema::dropIfExists('module_contribution_account_balances');
        Schema::dropIfExists('module_contribution_accounts');
        Schema::dropIfExists('expense_accounts');

        Schema::create('expense_accounts', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('organisation_id')->unsigned()->nullable()->index('organisation_id');
            $table->string('name', 100)->nullable();
            $table->string('description')->nullable();
            $table->enum('account_type', ['Current', 'Savings', 'Investment', 'Other'])->nullable();
            $table->smallInteger('bank_id')->unsigned()->nullable()->index('bank_id');
            $table->decimal('balance', 10, 2)->nullable();
            $table->integer('currency_id')->nullable()->index('currency_id');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('expense_accounts', function (Blueprint $table) {
            $table->foreign('organisation_id', 'module_contribution_accounts_ibfk_1')
                ->references('id')
                ->on('organisations')
                ->onUpdate('CASCADE')
                ->onDelete('CASCADE');
            $table->foreign('currency_id', 'module_contribution_accounts_ibfk_2')
                ->references('id')
                ->on('currencies')
                ->onUpdate('CASCADE')
                ->onDelete('NO ACTION');
            $table->foreign('bank_id', 'module_contribution_accounts_ibfk_3')
                ->references('id')
                ->on('banks')
                ->onUpdate('CASCADE')
                ->onDelete('NO ACTION');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('expense_accounts')) {
            foreach ([
                'module_contribution_accounts_ibfk_1',
                'module_contribution_accounts_ibfk_2',
                'module_contribution_accounts_ibfk_3',
            ] as $foreignKey) {
                $this->dropForeignKeyIfExists('expense_accounts', $foreignKey);
            }
        }

        Schema::dropIfExists('expense_accounts');

        Schema::create('module_contribution_accounts', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('organisation_id')->unsigned()->nullable()->index('organisation_id');
            $table->string('name', 100)->nullable();
            $table->string('description')->nullable();
            $table->enum('account_type', ['Current', 'Savings', 'Investment', 'Cash'])->nullable();
            $table->smallInteger('bank_id')->unsigned()->nullable()->index('bank_id');
            $table->decimal('amount', 10, 2)->nullable();
            $table->integer('currency_id')->nullable()->index('currency_id');
            $table->dateTime('created')->nullable();
            $table->dateTime('modified')->nullable();
            $table->boolean('deleted')->nullable()->default(0);
        });

        Schema::table('module_contribution_accounts', function (Blueprint $table) {
            $table->foreign('organisation_id', 'module_contribution_accounts_ibfk_1')
                ->references('id')
                ->on('organisations')
                ->onUpdate('CASCADE')
                ->onDelete('CASCADE');
            $table->foreign('currency_id', 'module_contribution_accounts_ibfk_2')
                ->references('id')
                ->on('currencies')
                ->onUpdate('CASCADE')
                ->onDelete('NO ACTION');
            $table->foreign('bank_id', 'module_contribution_accounts_ibfk_3')
                ->references('id')
                ->on('banks')
                ->onUpdate('CASCADE')
                ->onDelete('NO ACTION');
        });

        Schema::create('module_contribution_account_balances', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('organisation_id')->unsigned()->nullable()->index('organisation_id');
            $table->integer('module_contribution_account_id')->unsigned()->nullable()->index('module_contribution_account_id');
            $table->decimal('balance', 10, 2)->nullable();
            $table->dateTime('balance_dt')->nullable();
            $table->integer('member_account_id')->unsigned()->nullable()->index('member_account_id');
            $table->dateTime('created')->nullable();
            $table->dateTime('modified')->nullable();
            $table->boolean('deleted')->nullable()->default(0);
        });

        Schema::table('module_contribution_account_balances', function (Blueprint $table) {
            $table->foreign('organisation_id', 'module_contribution_account_balances_ibfk_1')
                ->references('id')
                ->on('organisations')
                ->onUpdate('CASCADE')
                ->onDelete('CASCADE');
            $table->foreign('module_contribution_account_id', 'module_contribution_account_balances_ibfk_2')
                ->references('id')
                ->on('module_contribution_accounts')
                ->onUpdate('CASCADE')
                ->onDelete('CASCADE');
            $table->foreign('member_account_id', 'module_contribution_account_balances_ibfk_3')
                ->references('id')
                ->on('member_accounts')
                ->onUpdate('CASCADE')
                ->onDelete('RESTRICT');
        });
    }
}
