<?php

namespace App\Models;

use App\Support\Access;
use App\Support\FormQuestions;
use Hekmatinasser\Verta\Verta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * ثبت نام مشتری از طریق صفحه عمومی (لینک ثابت که برای مشتریان ارسال یا در بیو پیج قرار داده می‌شود).
 * با هر ثبت نام یک سرنخ ساخته می‌شود (اگر شماره قبلاً ثبت نشده باشد) و تا وقتی در «لیست سرنخ ها» دیده نشده،
 * کنار منو زنگوله و در یادآوری‌ها اعلان نمایش داده می‌شود.
 */
class CustomerRegistration extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['customer_id', 'answers', 'is_new_customer', 'seen_at'];

    protected $casts = [
        'answers' => 'array',
        'is_new_customer' => 'boolean',
        'seen_at' => 'datetime',
    ];

    // ردیف‌های پاسخ (rows) فقط هنگام مشاهده فرم اضافه می‌شود (RegistrationController::answers)
    protected $appends = ['jalali_created_at'];

    // متن شرایط دریافت وام که پیش از سوالات نمایش داده می‌شود
    public static function intro(): string
    {
        return "📌 شرایط دریافت وام\n"
            . "لطفاً پیش از ثبت درخواست، از دارا بودن شرایط زیر اطمینان حاصل فرمایید:\n"
            . "✅ داشتن دسته‌چک صیادی (بانک صادرکننده تفاوتی ندارد)\n"
            . "✅ نداشتن چک برگشتی\n"
            . "✅ نداشتن اقساط معوقه مربوط به وام‌های شخصی یا وام‌هایی که ضمانت آن‌ها را بر عهده گرفته‌اید.\n"
            . "✅ داشتن حساب فعال در بانک ملت\n"
            . "از همکاری و اعتماد شما سپاسگزاریم.";
    }

    /**
     * سوالات فرم ثبت نام (همان سوالات فرم پرس‌لاین). کلیدها در answers ذخیره می‌شوند.
     * فرم‌های اولیه قدیمی اتوماسیون هم با همین سوالات ثبت شده‌اند (ستون‌های قدیمی AutomationCustomerSurvey).
     */
    public static function questions(): array
    {
        return [
            ['key' => 'full_name', 'type' => 'text', 'title' => 'نام و نام خانوادگی', 'placeholder' => 'نام و نام خانوادگی'],
            ['key' => 'national_code', 'type' => 'national_code', 'title' => 'کدملی خود را وارد کنید', 'label' => 'کد ملی', 'placeholder' => '۰۰۱۲۳۴۵۶۷۸'],
            ['key' => 'bill_id', 'type' => 'digits', 'title' => 'شناسه قبض برق'],
            ['key' => 'address', 'type' => 'textarea', 'title' => 'آدرس محل نصب'],
            ['key' => 'available_area', 'type' => 'number', 'title' => 'فضای در دسترس', 'suffix' => 'متر مربع'],
            ['key' => 'install_place', 'type' => 'single', 'title' => 'مکان نصب',
                'options' => ['پشت بام مسطح', 'سقف شیروانی', 'زمین خالی']],
            ['key' => 'building_age', 'type' => 'single', 'title' => 'سن بنا',
                'options' => ['تا ۵ سال', 'از ۶ تا ۱۰ سال', 'از ۱۱ تا ۱۵ سال', 'از ۱۶ تا ۲۰ سال', 'از ۲۱ تا ۲۵ سال', 'بیش از ۲۶ سال', 'نمیدانم']],
            ['key' => 'ownership', 'type' => 'single', 'title' => 'نوع مالکیت',
                'options' => ['مالک', 'استیجاری', 'مشاع']],
            ['key' => 'goal', 'type' => 'single', 'title' => 'هدف از نصب نیروگاه خورشیدی چیست؟', 'label' => 'هدف از نصب نیروگاه',
                'options' => [
                    'تامین برق مستقل(off_grid)(بدون اتصال به شبکه،با باتری برای تامین انرژی مستقل)',
                    'درآمدزایی از فروش برق(on_grid)(اتصال به شبکه برق و فروش انرژی مازاد به شبکه)',
                    'کسب درآمد+برق اضطراری به هنگام قطعی برق(hybrid)(ترکیب on_grid و باتری برای پایداری بیشتر)',
                ]],
            ['key' => 'property_type', 'type' => 'single', 'title' => 'مشخصات',
                'options' => ['خانه و ویلا', 'آپارتمان', 'تجاری', 'اداری/خدماتی', 'سایر']],
            ['key' => 'surface_material', 'type' => 'multiple', 'max' => 2, 'title' => 'جنس سطح',
                'options' => ['ایزوگام', 'بتن', 'موزاییک', 'فلزی', 'سایر']],
            ['key' => 'mobile', 'type' => 'mobile', 'title' => 'شماره موبایل خود را وارد کنید', 'label' => 'شماره موبایل', 'placeholder' => '۰۹۱۲۳۴۵۶۷۸۹'],
        ];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /**
     * ثبت نام‌هایی که هنوز در «لیست سرنخ ها» دیده نشده‌اند (برای زنگوله و یادآوری).
     * فقط آخرین ثبت نام هر سرنخ، تا وقتی هنوز سرنخ است و کاربر به آن دسترسی دارد.
     */
    public function scopePendingReview(Builder $query): Builder
    {
        return $query->whereNull('seen_at')
            ->whereHas('customer', fn($q) => Access::scopeCustomers($q->where('status', Customer::LEAD)))
            ->whereNotExists(fn($q) => $q->selectRaw('1')->from('customer_registrations as newer')
                ->whereColumn('newer.customer_id', 'customer_registrations.customer_id')
                ->whereColumn('newer.created_at', '>', 'customer_registrations.created_at'));
    }

    public function getRowsAttribute(): array
    {
        $answers = $this->answers ?? [];

        return FormQuestions::rows(self::questions(), fn($key) => $answers[$key] ?? null);
    }

    public function getJalaliCreatedAtAttribute()
    {
        return $this->created_at ? (new Verta($this->created_at))->format('Y/m/d ساعت H:i') : null;
    }
}
