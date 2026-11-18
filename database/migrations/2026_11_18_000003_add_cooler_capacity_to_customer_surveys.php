<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * فرم اولیه (درخواست بازدید و پیش‌قرارداد اولیه): ظرفیت کولر آبی و کولر گازی (چند هزار) به‌صورت دستی،
 * تا اگر چند دستگاه انتخاب شد ظرفیت هر کدام مشخص شود.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('automation_customer_surveys', function (Blueprint $table) {
            $table->string('water_cooler_capacity', 190)->nullable()->after('water_cooler_count')->comment('ظرفیت کولر(های) آبی');
            $table->string('gas_cooler_capacity', 190)->nullable()->after('gas_cooler_count')->comment('ظرفیت کولر(های) گازی');
        });
    }

    public function down(): void
    {
        Schema::table('automation_customer_surveys', function (Blueprint $table) {
            $table->dropColumn(['water_cooler_capacity', 'gas_cooler_capacity']);
        });
    }
};
