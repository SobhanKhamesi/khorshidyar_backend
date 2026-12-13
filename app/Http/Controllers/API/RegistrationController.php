<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\API\Contracts\ApiController;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerRegistration;
use App\Models\SourceSms;
use App\Services\SmsService;
use App\Support\Access;
use App\Support\FormQuestions;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * صفحه ثبت نام عمومی مشتری (لینک ثابت برای ارسال به مشتریان یا قرار دادن در بیو پیج).
 * پس از ثبت نام یک سرنخ در سامانه ساخته می‌شود، کنار منوی «لیست سرنخ ها» زنگوله نمایش داده می‌شود
 * و برای کاربران یک یادآوری سیستمی ثبت می‌شود (App\Support\SystemReminders).
 */
class RegistrationController extends Controller
{
    private ApiController $apiController;
    private SmsService $smsService;

    public function __construct(ApiController $apiController, SmsService $smsService)
    {
        $this->apiController = $apiController;
        $this->smsService = $smsService;
    }

    // ---------- مسیرهای عمومی (بدون ورود) ----------

    public function show()
    {
        return $this->apiController->respondData([
            'questions' => CustomerRegistration::questions(),
        ]);
    }

    public function submit(Request $request)
    {
        $questions = CustomerRegistration::questions();
        FormQuestions::normalize($request, $questions);
        $answers = $this->validate($request, FormQuestions::rules($questions), FormQuestions::messages($questions));
        $answers = collect($answers)->only(array_column($questions, 'key'))
            ->map(fn($v) => is_string($v) ? trim($v) : $v)->all();

        $registration = DB::transaction(function () use ($answers) {
            // اگر این شماره قبلاً در سامانه ثبت شده، هیچ چیزی ساخته نمی‌شود و پیامکی هم ارسال نمی‌شود
            if (Customer::where('contact_number', $answers['mobile'])->lockForUpdate()->exists())
                return null;

            $customer = Customer::create([
                'status' => Customer::LEAD,
                'name' => $answers['full_name'],
                'national_code' => $answers['national_code'],
                'address' => $answers['address'],
                'contact_number' => $answers['mobile'],
                'lead_status' => 4, // تماس گرفته نشد
                'description' => 'ثبت نام آنلاین توسط مشتری',
                'user_id' => null,
            ]);

            return CustomerRegistration::create([
                'customer_id' => $customer->id,
                'answers' => $answers,
                'is_new_customer' => true,
            ]);
        });

        if (!$registration)
            return $this->apiController->respond([
                'message' => 'شماره موبایل شما قبلاً در سامانه ثبت شده است. کارشناسان ما به‌زودی با شما تماس می‌گیرند.',
                'duplicate' => true,
            ], 409);

        $this->notifyStaff($registration, $answers);
        $this->welcomeCustomer($answers['mobile']);

        return $this->apiController->respondCreated('ثبت نام شما با موفقیت انجام شد. کارشناسان ما به‌زودی با شما تماس می‌گیرند.');
    }

    // ---------- مسیرهای کارتابل ----------

    /**
     * آخرین فرم ثبت نام یک سرنخ؛ با مشاهده آن، اعلانش خوانده شده در نظر گرفته می‌شود.
     */
    public function answers(Customer $customer)
    {
        Access::ensureCustomer($customer);
        $registration = CustomerRegistration::where('customer_id', $customer->id)->latest()->first();
        if (!$registration)
            return $this->apiController->respondError('فرم ثبت نامی برای این سرنخ ثبت نشده است');

        if (!$registration->seen_at)
            $registration->update(['seen_at' => Carbon::now()]);

        return $this->apiController->respondData($registration->append('rows'));
    }

    // ثبت نام‌هایی که هنوز در لیست سرنخ ها دیده نشده‌اند (زنگوله کنار منو)
    public static function unseenCount(): int
    {
        return CustomerRegistration::pendingReview()->count();
    }

    /**
     * پیامک خوش‌آمدگویی به مشتری؛ متن از قالب «ثبت نام آنلاین» در تنظیمات خوانده می‌شود.
     * (فقط ارسال می‌شود؛ جدول پیامک‌ها به کاربر ارسال کننده نیاز دارد و این مسیر عمومی است)
     */
    private function welcomeCustomer(string $mobile): void
    {
        $content = trim((string)SourceSms::where('title', CustomerRegistration::SMS_TEMPLATE_TITLE)->value('description'))
            ?: CustomerRegistration::DEFAULT_SMS_TEXT;

        $this->smsService->send($mobile, $content);
    }

    private function notifyStaff(CustomerRegistration $registration, array $answers): void
    {
        // مدیر (ADMIN_NOTIFY_MOBILES) + کاربران اعلان (STAFF_NOTIFY_MOBILES)، بدون تکرار
        $mobiles = array_values(array_unique(array_merge(
            config('services.raygan_sms.admin_mobiles', []),
            config('services.raygan_sms.staff_mobiles', [])
        )));
        if (!$mobiles)
            return;

        $content = ($registration->is_new_customer
                ? 'سرنخ جدید از طریق صفحه ثبت نام آنلاین ثبت شد:'
                : 'ثبت نام آنلاین مجدد با شماره‌ای که قبلاً در سامانه ثبت شده:')
            . "\n«" . $answers['full_name'] . "»\n"
            . 'شماره تماس: ' . $answers['mobile'] . "\n"
            . 'جهت بررسی به «لیست سرنخ ها» مراجعه نمایید.';

        // پیامک کاربران فقط ارسال می‌شود (جدول پیامک‌ها به کاربر ارسال کننده نیاز دارد)
        $this->smsService->sendMany($mobiles, $content);
    }
}
