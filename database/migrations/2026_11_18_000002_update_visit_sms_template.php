<?php

use App\Models\SourceSms;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * متن جدید قالب «فرم بازدید» (تاریخ بازدید + اطلاعات کارشناس فنی).
 * فقط اگر متن قالب همان پیش‌فرض قدیمی باشد عوض می‌شود تا متن ویرایش شده‌ی کاربر از بین نرود.
 */
return new class extends Migration {
    private const OLD_TEXT = 'لطفاً فرم بازدید را از طریق لینک زیر تکمیل نمایید.';

    public function up(): void
    {
        DB::table('sms_categories')
            ->where('title', SourceSms::VISIT_TITLE)
            ->where(fn($q) => $q->where('description', self::OLD_TEXT)->orWhereNull('description')->orWhere('description', ''))
            ->update(['description' => SourceSms::VISIT_DEFAULT_TEXT, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('sms_categories')
            ->where('title', SourceSms::VISIT_TITLE)
            ->where('description', SourceSms::VISIT_DEFAULT_TEXT)
            ->update(['description' => self::OLD_TEXT, 'updated_at' => now()]);
    }
};
