<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\API\Contracts\ApiController;
use App\Http\Controllers\API\Contracts\ApiHelper;
use App\Http\Controllers\Controller;
use App\Models\Automation;
use App\Models\AutomationCustomerSurvey;
use App\Models\Customer;
use App\Models\CustomerIntakeForm;
use App\Models\Sms;
use App\Models\SourceSms;
use App\Services\SmsService;
use Carbon\Carbon;
use App\Support\Access;
use App\Support\FormQuestions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * فرم اولیه («فرم درخواست بازدید و پیش‌قرارداد اولیه») که مشتری/سرنخ خودش تکمیل می‌کند:
 * ۱) کاربر از صفحه ثبت درخواست، لینک فرم را برای مشتری پیامک می‌کند و درخواست در کارتابل ساخته می‌شود.
 * ۲) مشتری از طریق لینک عمومی فرم را تکمیل، تأیید و امضا می‌کند.
 * ۳) پس از تکمیل، به کاربران پیامک ارسال و در کارتابل اعلان نمایش داده می‌شود.
 *
 * (صفحه ثبت نام عمومی مشتری که سرنخ می‌سازد در RegistrationController است.)
 */
class IntakeFormController extends Controller
{
    const MAX_BILL_IMAGES = 3;

    private ApiController $apiController;
    private ApiHelper $apiHelper;
    private SmsService $smsService;

    public function __construct(ApiController $apiController, ApiHelper $apiHelper, SmsService $smsService)
    {
        $this->apiController = $apiController;
        $this->apiHelper = $apiHelper;
        $this->smsService = $smsService;
    }

    /**
     * ارسال لینک فرم اولیه برای مشتری.
     * با customer یک درخواست جدید در کارتابل ساخته می‌شود؛ با automation لینک برای همان درخواست (دوباره) ارسال می‌شود.
     */
    public function send(Request $request)
    {
        $this->validate($request, [
            'customer' => 'required_without:automation',
            'automation' => 'nullable',
        ], [
            'customer.required_without' => 'مشتری را انتخاب نمایید',
        ]);

        Access::ensureSales();
        $automation = $request->input('automation') ? Automation::findOrFail($request->input('automation')) : null;
        if ($automation)
            Access::ensureAutomation($automation);
        $customer = $automation ? $automation->customer : Customer::findOrFail($request->input('customer'));
        Access::ensureCustomer($customer);

        if (!$customer->contact_number)
            return $this->apiController->respondValidationError('برای این مشتری شماره تماس ثبت نشده است');

        $referrerPercent = $this->apiHelper->referrerPercent($request);

        $form = DB::transaction(function () use ($automation, $customer, $referrerPercent, $request) {
            if (!$automation) {
                $automation = Automation::create([
                    'status' => Automation::REQUEST,
                    'user_id' => auth()->id(),
                    'customer_id' => $customer->id,
                    'referrer_percent' => $customer->referrer_id ? ($referrerPercent ?? $customer->referrer_percent) : null,
                    'description' => $request->input('description'),
                ]);
            }

            // اگر فرم تکمیل نشده‌ای برای این درخواست وجود دارد، همان لینک دوباره ارسال می‌شود
            return CustomerIntakeForm::where('automation_id', $automation->id)->whereNull('submitted_at')->latest()->first()
                ?? CustomerIntakeForm::create([
                    'token' => CustomerIntakeForm::generateToken(),
                    'customer_id' => $customer->id,
                    'automation_id' => $automation->id,
                    'sent_by' => auth()->id(),
                ]);
        });

        $content = SourceSms::renderWithLink(
            CustomerIntakeForm::SMS_TEMPLATE_TITLE, CustomerIntakeForm::DEFAULT_SMS_TEXT, $form->link()
        );

        $sms = $this->smsService->sendAndLog($customer, $content);
        $form->update(['sms_sent' => $sms->count > 0]);

        $message = $sms->count > 0
            ? 'لینک فرم اولیه برای مشتری پیامک شد و درخواست در کارتابل ثبت شد'
            : 'درخواست در کارتابل ثبت شد اما ارسال پیامک با خطا مواجه شد؛ لینک فرم را می‌توانید دستی ارسال کنید';

        return $this->apiController->respondCreated($message, [
            'automation_id' => $form->automation_id,
            'link' => $form->link(),
            'sms_sent' => $sms->count > 0,
        ]);
    }

    // ---------- مسیرهای عمومی (بدون ورود) ----------

    public function show($token)
    {
        $form = CustomerIntakeForm::with('customer')->where('token', $token)->first();
        if (!$form)
            return $this->apiController->respondError('لینک فرم نامعتبر است');

        $customer = $form->customer;

        return $this->apiController->respondData([
            'is_submitted' => $form->is_submitted,
            'intro' => AutomationCustomerSurvey::intro(),
            'agreement' => AutomationCustomerSurvey::agreement(),
            'sections' => AutomationCustomerSurvey::SECTIONS,
            'questions' => AutomationCustomerSurvey::questions(),
            'max_bill_images' => self::MAX_BILL_IMAGES,
            // مقادیر اولیه از اطلاعات ثبت شده مشتری
            'defaults' => $form->is_submitted ? (object)[] : [
                'full_name' => $customer?->name,
                'national_code' => $customer?->national_code,
                'mobile' => $customer?->contact_number,
                'city' => $customer?->city,
                'address' => $customer?->address,
            ],
        ]);
    }

    public function submit(Request $request, $token)
    {
        $form = CustomerIntakeForm::with('customer')->where('token', $token)->first();
        if (!$form)
            return $this->apiController->respondError('لینک فرم نامعتبر است');
        if ($form->is_submitted)
            return $this->apiController->respondError('این فرم قبلاً تکمیل و ارسال شده است');

        $questions = AutomationCustomerSurvey::questions();
        FormQuestions::normalize($request, $questions);
        $answers = $this->validate($request, FormQuestions::rules($questions) + [
                'agree' => ['accepted'],
                'signer_name' => ['required', 'string', 'max:100'],
                'signature' => ['required', 'string', 'max:500000', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/'],
                'bill_images' => ['nullable', 'array', 'max:' . self::MAX_BILL_IMAGES],
                'bill_images.*' => ['string', 'max:3000000', 'regex:/^data:image\/(jpeg|png|webp);base64,[A-Za-z0-9+\/=]+$/'],
            ], FormQuestions::messages($questions) + [
                'agree.accepted' => 'لطفاً تأییدیه متقاضی را مطالعه و تأیید کنید',
                'signer_name.required' => 'نام متقاضی را برای تأیید فرم وارد کنید',
                'signature.required' => 'لطفاً فرم را امضا کنید',
                'signature.regex' => 'تصویر امضا نامعتبر است',
                'signature.max' => 'تصویر امضا بیش از حد بزرگ است',
                'bill_images.max' => 'حداکثر ' . self::MAX_BILL_IMAGES . ' تصویر قابل بارگذاری است',
                'bill_images.*.max' => 'حجم تصویر بارگذاری شده بیش از حد مجاز است',
                'bill_images.*.regex' => 'فایل بارگذاری شده باید تصویر باشد',
            ]);

        $survey = [];
        foreach (AutomationCustomerSurvey::keys() as $key)
            $survey[$key] = ($answers[$key] ?? null) === '' ? null : ($answers[$key] ?? null);
        $survey['request_types'] = array_values($survey['request_types'] ?? []);
        $survey += [
            'bill_images' => array_values($answers['bill_images'] ?? []),
            'signer_name' => trim($answers['signer_name']),
            'signature' => $answers['signature'],
            'agreed_at' => Carbon::now(),
        ];

        // پاسخ‌ها به‌عنوان فرم بازدید «ثبت شده از مشتری» روی همین درخواست ذخیره می‌شوند و بعداً در سامانه قابل ویرایش‌اند
        DB::transaction(function () use ($form, $survey) {
            if ($form->automation_id) {
                AutomationCustomerSurvey::updateOrCreate(['automation_id' => $form->automation_id], $survey);
                // اگر هنوز فرم بازدیدی (خانگی/صنعتی) برای درخواست ثبت نشده، نوع فرم بازدید «ثبت شده از مشتری» می‌شود
                // ستون survey_type مقدار null نمی‌پذیرد و «بدون فرم» به‌صورت ۰ ذخیره می‌شود
                Automation::whereKey($form->automation_id)
                    ->where(fn($q) => $q->whereNull('survey_type')->orWhere('survey_type', 0))
                    ->update(['survey_type' => Automation::CUSTOMER]);
            }
            $form->update(['submitted_at' => Carbon::now()]);
        });

        // اطلاعات خالی پرونده مشتری از روی فرم تکمیل می‌شود (اطلاعات موجود بازنویسی نمی‌شود)
        $customer = $form->customer;
        if ($customer) {
            $fill = array_filter([
                'national_code' => $customer->national_code ? null : $answers['national_code'],
                'address' => $customer->address ? null : $answers['address'],
                'city' => $customer->city ? null : $answers['city'],
                'contact_number1' => ($customer->contact_number1 || $answers['mobile'] === $customer->contact_number) ? null : $answers['mobile'],
            ]);
            if ($fill)
                $customer->update($fill);
        }

        $this->notifyStaff($form, $answers);

        return $this->apiController->respondCreated('درخواست بازدید و پیش‌قرارداد اولیه شما با موفقیت ثبت شد. کارشناسان خورشید یار یزد به‌زودی با شما تماس می‌گیرند.');
    }

    // ---------- مسیرهای کارتابل ----------

    // وضعیت لینک فرم اولیه یک درخواست؛ با مشاهده فرم تکمیل شده، اعلان آن خوانده شده در نظر گرفته می‌شود
    // (پاسخ‌ها به‌عنوان فرم بازدید درخواست در automation/{id} برگردانده می‌شوند)
    public function answers(Automation $automation)
    {
        Access::ensureAutomation($automation);
        $form = CustomerIntakeForm::where('automation_id', $automation->id)->latest()->first();
        if (!$form)
            return $this->apiController->respondError('فرم اولیه‌ای برای این درخواست ارسال نشده است');

        if ($form->is_submitted && !$form->seen_at)
            $form->update(['seen_at' => Carbon::now()]);

        return $this->apiController->respondData([
            'is_submitted' => $form->is_submitted,
            'sms_sent' => $form->sms_sent,
            'link' => $form->link(),
            'jalali_created_at' => $form->jalali_created_at,
            'jalali_submitted_at' => $form->jalali_submitted_at,
        ]);
    }

    // فرم‌های تکمیل شده‌ای که هنوز در کارتابل دیده نشده‌اند (برای اعلان)
    public static function unseenSubmittedCount(): int
    {
        return CustomerIntakeForm::pendingReview()->count();
    }

    // سوالات فرم «ثبت شده از مشتری» برای فرم ثبت/ویرایش درخواست در سامانه
    public function questions()
    {
        return $this->apiController->respondData(AutomationCustomerSurvey::questions());
    }

    private function notifyStaff(CustomerIntakeForm $form, array $answers): void
    {
        $mobiles = config('services.raygan_sms.staff_mobiles', []);
        if (!$mobiles)
            return;

        $customer = $form->customer;
        $kind = match ($customer?->status) {
            Customer::LEAD => 'سرنخ',
            Customer::OPPORTUNITY => 'فرصت',
            default => 'مشتری',
        };
        $content = "فرم درخواست بازدید و پیش‌قرارداد اولیه توسط {$kind} «" . ($customer?->name ?? $answers['full_name'] ?? '-') . "» تکمیل شد.\n"
            . 'شماره تماس: ' . ($answers['mobile'] ?? '-') . "\n"
            . 'جهت بررسی به کارتابل «درخواست ها» مراجعه نمایید.';

        $sent = $this->smsService->sendMany($mobiles, $content);

        Sms::create([
            'receivers' => $sent,
            'count' => count($sent),
            'body' => $content,
            'sent_at' => Carbon::now(),
            'customer_id' => $customer?->id,
            'user_id' => $form->sent_by,
        ]);
    }
}
