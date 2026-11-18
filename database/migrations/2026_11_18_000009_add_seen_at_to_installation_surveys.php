<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نظرسنجی ثبت شده تا وقتی در لیست سرویس‌های نصب دیده نشده، به‌صورت یادآوری و علامت منو اعلام می‌شود.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('installation_surveys', function (Blueprint $table) {
            $table->timestamp('seen_at')->nullable()->after('submitted_at')->comment('زمان مشاهده‌ی نتیجه توسط مدیر');
        });
    }

    public function down(): void
    {
        Schema::table('installation_surveys', fn(Blueprint $table) => $table->dropColumn('seen_at'));
    }
};
