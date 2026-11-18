<?php

namespace App\Models;

use App\Traits\Uuids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SourceSms extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'sms_categories';

    protected $fillable = [
        'title',
        'description',
        'user_id'
    ];

    protected $appends = ['hint'];

    // جانگهدار لینک در متن قالب پیامک؛ کاربر می‌تواند جای آن را در متن تنظیم کند
    const LINK_PLACEHOLDER = '{link}';

    // قالب پیامک تاریخ بازدید (AutomationController::SmsSurveys)
    const VISIT_TITLE = 'فرم بازدید';

    const VISIT_DEFAULT_TEXT = "بازدید از محل نصب نیروگاه خورشیدی شما در تاریخ {date} ثبت شد.\n\n"
        . "کارشناس فنی: {expert}\n"
        . "شماره تماس کارشناس: {expert_mobile}";

    /**
     * زمان ارسال هر قالب سیستمی (کلید = عنوان قالب) برای نمایش در تنظیمات.
     * قالب‌هایی که اینجا نیستند فقط به‌صورت دستی (ارسال پیامک) استفاده می‌شوند.
     */
    public static function hints(): array
    {
        return [
            'خوش آمدگویی' => 'هنگام ثبت سرنخ جدید توسط کاربر (در صورت انتخاب «ارسال پیامک») برای مشتری ارسال می‌شود.',
            CustomerRegistration::SMS_TEMPLATE_TITLE => 'به‌صورت خودکار پس از تکمیل فرم ثبت نام آنلاین (صفحه /register) برای مشتری ارسال می‌شود.',
            CustomerIntakeForm::SMS_TEMPLATE_TITLE => 'هنگام «ارسال لینک فرم اولیه» برای مشتری ارسال می‌شود. {link} جای لینک فرم است.',
            self::VISIT_TITLE => 'هنگام ثبت درخواست بازدید (در صورت انتخاب «ارسال پیامک») برای مشتری ارسال می‌شود. {date} تاریخ بازدید، {expert} نام و {expert_mobile} شماره کارشناس فنی است.',
            'تشکر از خرید' => 'هنگام ثبت فروش موفق (در صورت انتخاب «ارسال پیامک») برای مشتری ارسال می‌شود.',
            Rating::SMS_TEMPLATE_TITLE => 'هنگام ارسال لینک نظرسنجی خدمات پس از فروش برای مشتری ارسال می‌شود. {link} جای لینک نظرسنجی است.',
            InstallationSurvey::SMS_TEMPLATE_TITLE => 'پس از تکمیل نهایی سرویس نصب (و با ارسال مجدد لینک نظرسنجی) برای مشتری ارسال می‌شود. {link} جای لینک نظرسنجی است.',
            'تبریک تولد' => 'هنگام تکمیل یادآوری تولد مشتری (در صورت انتخاب «ارسال پیامک تبریک») برای مشتری ارسال می‌شود.',
        ];
    }

    public function getHintAttribute(): ?string
    {
        return self::hints()[$this->title] ?? null;
    }

    /**
     * متن قالب را می‌خواند (یا متن پیش‌فرض) و جانگهدارهای {key} را با مقادیر جایگزین می‌کند.
     * اگر کاربر جانگهداری را از متن حذف کرده باشد، آن مقدار با برچسبش به انتهای پیام اضافه می‌شود.
     *
     * @param array $vars [key => [label, value]]
     */
    public static function render(string $title, string $default, array $vars): string
    {
        $text = trim((string)self::where('title', $title)->value('description')) ?: $default;
        $missing = [];

        foreach ($vars as $key => [$label, $value]) {
            $placeholder = '{' . $key . '}';
            if (str_contains($text, $placeholder))
                $text = str_replace($placeholder, $value, $text);
            else
                $missing[] = "{$label}: {$value}";
        }

        return $missing ? rtrim($text) . "\n\n" . implode("\n", $missing) : $text;
    }

    /**
     * متن قالب پیامک با عنوان داده شده را برمی‌گرداند و {link} را با لینک جایگزین می‌کند.
     * اگر قالب {link} نداشته باشد، لینک (با پیشوند اختیاری) به انتهای متن اضافه می‌شود.
     */
    public static function renderWithLink(string $title, string $default, string $link, string $fallbackPrefix = ''): string
    {
        $template = self::where('title', $title)->value('description') ?: $default;

        if (str_contains($template, self::LINK_PLACEHOLDER))
            return str_replace(self::LINK_PLACEHOLDER, $link, $template);

        return rtrim($template) . "\n\n" . $fallbackPrefix . $link;
    }

}
