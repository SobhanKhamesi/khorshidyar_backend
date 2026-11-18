<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * حسابی که مبلغ پرداختی نقدی به آن واریز شده است (متن آزاد).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('automation_payments', function (Blueprint $table) {
            $table->string('deposit_account')->nullable()->after('amount')->comment('حساب واریز شده');
        });
    }

    public function down(): void
    {
        Schema::table('automation_payments', fn(Blueprint $table) => $table->dropColumn('deposit_account'));
    }
};
