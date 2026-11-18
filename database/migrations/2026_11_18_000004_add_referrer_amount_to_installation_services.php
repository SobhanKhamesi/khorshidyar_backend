<?php

use App\Services\ProjectProfitService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سهم معرف فقط در مرحله‌ی تکمیل نهایی سرویس نصب و از سود نهایی پروژه محاسبه و در این ستون ذخیره می‌شود.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('installation_services', function (Blueprint $table) {
            $table->bigInteger('referrer_amount')->nullable()->after('final_profit')
                ->comment('سهم معرف (درصد معرف × سود نهایی؛ فقط پس از تکمیل نهایی)');
        });

        // محاسبه‌ی مجدد سود همه‌ی سرویس‌ها با قاعده‌ی جدید سهم معرف
        DB::table('installation_services')->pluck('id')
            ->each(fn($id) => ProjectProfitService::refreshById($id));
    }

    public function down(): void
    {
        Schema::table('installation_services', fn(Blueprint $table) => $table->dropColumn('referrer_amount'));
    }
};
