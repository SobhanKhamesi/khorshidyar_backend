<?php

use App\Models\InstallationSurvey;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * قالب پیامک نظرسنجی سرویس نصب تا در تنظیمات > قالب پیامک نمایش داده شود و قابل ویرایش باشد.
 */
return new class extends Migration {
    public function up(): void
    {
        if (DB::table('sms_categories')->where('title', InstallationSurvey::SMS_TEMPLATE_TITLE)->exists())
            return;

        $userId = DB::table('users')->where('role', User::ADMIN)->value('id') ?? DB::table('users')->value('id');
        if (!$userId)
            return; // نصب تازه؛ SmsTemplateSeeder قالب را می‌سازد

        DB::table('sms_categories')->insert([
            'id' => (string)Str::uuid(),
            'title' => InstallationSurvey::SMS_TEMPLATE_TITLE,
            'description' => InstallationSurvey::DEFAULT_SMS_TEXT,
            'user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('sms_categories')->where('title', InstallationSurvey::SMS_TEMPLATE_TITLE)->delete();
    }
};
