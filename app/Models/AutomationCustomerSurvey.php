<?php

namespace App\Models;

use App\Support\FormQuestions;
use Hekmatinasser\Verta\Verta;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * فرم بازدید نوع «ثبت شده از مشتری» (survey_type = 3):
 * «فرم درخواست بازدید و پیش‌قرارداد اولیه» که مشتری از طریق لینک پیامک شده هنگام ثبت درخواست تکمیل می‌کند
 * و بعداً در سامانه قابل ویرایش است.
 * فرم‌های قدیمی با سوالات قبلی (همان سوالات فرم ثبت نام؛ CustomerRegistration::questions) ثبت شده‌اند
 * و پاسخ‌های قدیمی‌شان همچنان نمایش داده می‌شود.
 */
class AutomationCustomerSurvey extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'automation_customer_surveys';

    // ستون‌های فرم قدیمی که دیگر پرسیده نمی‌شوند
    const LEGACY_KEYS = ['bill_id', 'available_area', 'install_place', 'building_age', 'ownership', 'goal', 'surface_material'];

    const SECTIONS = [
        1 => 'مشخصات متقاضی',
        2 => 'نوع درخواست',
        3 => 'مصرف تقریبی برق',
        4 => 'ظرفیت موردنظر',
        5 => 'توضیحات تکمیلی مشتری',
    ];

    protected $fillable = [
        'automation_id', 'full_name', 'national_code', 'city', 'mobile', 'property_type', 'address',
        'request_types', 'water_cooler_count', 'water_cooler_capacity', 'gas_cooler_count', 'gas_cooler_capacity', 'fridge', 'water_pump', 'lighting', 'other_consumers',
        'capacity', 'description', 'bill_images', 'signer_name', 'signature', 'agreed_at',
        // فرم قدیمی
        'bill_id', 'available_area', 'install_place', 'building_age', 'ownership', 'goal', 'surface_material',
    ];

    protected $casts = [
        'request_types' => 'array',
        'bill_images' => 'array',
        'surface_material' => 'array',
        'available_area' => 'float',
        'agreed_at' => 'datetime',
    ];

    // پاسخ‌ها به‌صورت «عنوان سوال / مقدار» برای نمایش
    protected $appends = ['rows', 'jalali_agreed_at'];

    /**
     * سوالات فرم (مطابق فرم کاغذی «درخواست بازدید و پیش‌قرارداد اولیه»). کلید هر سوال نام ستون همین جدول است.
     * فرم عمومی مشتری و فرم ویرایش در سامانه هر دو از همین تعریف ساخته می‌شوند.
     * تاییدیه، امضا و تصویر قبض جدا از سوالات در فرم عمومی گرفته می‌شوند.
     */
    public static function questions(): array
    {
        return [
            ['section' => 1, 'key' => 'full_name', 'type' => 'text', 'title' => 'نام و نام خانوادگی'],
            ['section' => 1, 'key' => 'national_code', 'type' => 'national_code', 'title' => 'کد ملی', 'placeholder' => '۰۰۱۲۳۴۵۶۷۸'],
            ['section' => 1, 'key' => 'mobile', 'type' => 'phone', 'title' => 'شماره تماس', 'placeholder' => '۰۹۱۲۳۴۵۶۷۸۹'],
            ['section' => 1, 'key' => 'city', 'type' => 'text', 'title' => 'شهر / روستا'],
            ['section' => 1, 'key' => 'property_type', 'type' => 'text', 'title' => 'نوع ملک', 'maxlength' => 50,
                'placeholder' => 'مثلاً منزل ویلایی، آپارتمان، باغ، کارگاه، واحد تجاری'],
            ['section' => 1, 'key' => 'address', 'type' => 'textarea', 'title' => 'آدرس کامل پروژه'],

            ['section' => 2, 'key' => 'request_types', 'type' => 'multiple', 'title' => 'نوع درخواست',
                'options' => ['نیروگاه متصل به شبکه', 'آفگرید / برق اضطراری', 'نیروگاه هیبریدی با باتری', 'فقط مشاوره و بازدید']],

            ['section' => 3, 'key' => 'water_cooler_count', 'type' => 'number', 'required' => false, 'maxvalue' => 1000, 'title' => 'تعداد کولر آبی'],
            // ظرفیت فقط وقتی تعداد کولر وارد شده نمایش داده می‌شود و اجباری است (depends_on)؛ برای چند دستگاه ظرفیت هر کدام نوشته شود
            ['section' => 3, 'key' => 'water_cooler_capacity', 'type' => 'text', 'depends_on' => 'water_cooler_count', 'maxlength' => 190,
                'title' => 'ظرفیت کولر آبی (چند هزار)', 'placeholder' => 'مثلاً ۴ هزار؛ برای چند دستگاه: ۱ دستگاه ۴ هزار و ۱ دستگاه ۷ هزار'],
            ['section' => 3, 'key' => 'gas_cooler_count', 'type' => 'number', 'required' => false, 'maxvalue' => 1000, 'title' => 'تعداد کولر گازی'],
            ['section' => 3, 'key' => 'gas_cooler_capacity', 'type' => 'text', 'depends_on' => 'gas_cooler_count', 'maxlength' => 190,
                'title' => 'ظرفیت کولر گازی (چند هزار)', 'placeholder' => 'مثلاً ۱۸ هزار؛ برای چند دستگاه: ۱ دستگاه ۱۸ هزار و ۱ دستگاه ۲۴ هزار'],
            ['section' => 3, 'key' => 'fridge', 'type' => 'text', 'required' => false, 'title' => 'یخچال / فریزر'],
            ['section' => 3, 'key' => 'water_pump', 'type' => 'text', 'required' => false, 'title' => 'پمپ آب'],
            ['section' => 3, 'key' => 'lighting', 'type' => 'text', 'required' => false, 'title' => 'روشنایی'],
            ['section' => 3, 'key' => 'other_consumers', 'type' => 'text', 'required' => false, 'maxlength' => 190, 'title' => 'سایر مصرف‌کننده‌ها'],

            ['section' => 4, 'key' => 'capacity', 'type' => 'single', 'title' => 'ظرفیت موردنظر',
                'options' => ['۵ کیلووات', '۶ کیلووات', '۱۰ کیلووات', '۱۵ کیلووات', '۲۰ کیلووات', 'هنوز نمی‌دانم']],

            ['section' => 5, 'key' => 'description', 'type' => 'textarea', 'required' => false, 'title' => 'توضیحات تکمیلی مشتری',
                'placeholder' => 'توضیحات درباره مصرف برق، محل نصب پنل، متراژ پشت‌بام یا زمین، سایه‌اندازی، نوع سازه موردنظر و انتظارات متقاضی'],
        ];
    }

    protected static function booted(): void
    {
        // بدون کولر، ظرفیت آن هم ذخیره نمی‌شود (هم فرم مشتری و هم فرم کارشناس)
        static::saving(function (self $survey) {
            foreach (self::questions() as $q)
                if (isset($q['depends_on']) && !((float)$survey->getAttribute($q['depends_on']) > 0))
                    $survey->setAttribute($q['key'], null);
        });
    }

    public static function keys(): array
    {
        return array_column(self::questions(), 'key');
    }

    // متن ابتدای فرم عمومی
    public static function intro(): string
    {
        return 'لطفاً اطلاعات زیر با دقت تکمیل شود تا کارشناسان خورشیدیار یزد پس از بررسی اولیه، '
            . 'برای هماهنگی بازدید محل پروژه و ارائه پیشنهاد فنی و مالی با متقاضی تماس بگیرند.';
    }

    // متن تاییدیه متقاضی (بخش ۶ فرم)
    public static function agreement(): string
    {
        return 'اینجانب تأیید می‌نمایم که اطلاعات واردشده در این فرم، جهت بررسی اولیه، مشاوره، بازدید محل پروژه و تهیه پیشنهاد فنی و مالی '
            . 'در اختیار شرکت خورشیدیار یزد قرار می‌گیرد. تکمیل این فرم به منزله عقد قرارداد قطعی نمی‌باشد و مبلغ نهایی، نوع تجهیزات، '
            . 'ظرفیت قابل اجرا، شرایط پرداخت، زمان اجرا و سایر تعهدات طرفین، پس از بازدید محل پروژه و تأیید کتبی طرفین مشخص خواهد شد. '
            . 'همچنین اینجانب متعهد می‌گردم اطلاعات اعلام‌شده از جمله مشخصات فردی، شماره تماس، آدرس پروژه، نوع مصرف برق و شرایط محل نصب را '
            . 'به‌صورت صحیح و کامل وارد نمایم.';
    }

    public function getRowsAttribute(): array
    {
        // سوال وابسته (ظرفیت کولر) فقط وقتی سوال اصلی پاسخ دارد نمایش داده می‌شود
        $questions = array_values(array_filter(self::questions(),
            fn($q) => !isset($q['depends_on']) || (float)$this->getAttribute($q['depends_on']) > 0));
        $rows = FormQuestions::rows($questions, fn($key) => $this->getAttribute($key));

        // پاسخ‌های فرم قدیمی (فقط اگر مقدار داشته باشند)
        $legacy = array_filter(CustomerRegistration::questions(), fn($q) => in_array($q['key'], self::LEGACY_KEYS, true));
        foreach (FormQuestions::rows($legacy, fn($key) => $this->getAttribute($key)) as $row)
            if ($row['value'] !== null && $row['value'] !== '')
                $rows[] = $row;

        if ($this->agreed_at) {
            $rows[] = ['key' => 'signer_name', 'title' => 'تأیید و امضای متقاضی', 'value' => $this->signer_name];
            $rows[] = ['key' => 'agreed_at', 'title' => 'تاریخ تأیید', 'value' => $this->jalali_agreed_at];
        }

        return $rows;
    }

    public function getJalaliAgreedAtAttribute()
    {
        return $this->agreed_at ? (new Verta($this->agreed_at))->format('Y/m/d ساعت H:i') : null;
    }

    public function automation()
    {
        return $this->belongsTo(Automation::class, 'automation_id');
    }
}
