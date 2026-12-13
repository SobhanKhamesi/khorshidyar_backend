<?php

namespace App\Models;

use App\Support\PersianNumber;
use Hekmatinasser\Verta\Verta;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * قرارداد طراحی، تأمین، نصب و راه‌اندازی نیروگاه خورشیدی برای یک اتوماسیون فروش.
 * پیش‌نویس توسط کاربران ویرایش می‌شود؛ پس از تایید ادمین متن نهایی (snapshot) ثابت و لینک برای مشتری ارسال می‌شود
 * و مشتری قرارداد را به‌صورت دیجیتال امضا می‌کند.
 */
class AutomationContract extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'automation_contracts';

    const DRAFT = 0;     // پیش‌نویس / نیازمند تایید
    const APPROVED = 1;  // تایید ادمین و ارسال برای مشتری
    const SIGNED = 2;    // امضا شده توسط مشتری

    protected $fillable = [
        'automation_id', 'token', 'status', 'revision', 'amendment_reason', 'fields', 'snapshot', 'approved_by', 'approved_at', 'sms_sent', 'sent_at',
        'viewed_at', 'signer_name', 'signature', 'signer_ip', 'signed_at', 'signed_seen_at',
    ];

    protected $casts = [
        'status' => 'integer',
        'revision' => 'integer',
        'fields' => 'array',
        'snapshot' => 'array',
        'sms_sent' => 'boolean',
        'approved_at' => 'datetime',
        'sent_at' => 'datetime',
        'viewed_at' => 'datetime',
        'signed_at' => 'datetime',
        'signed_seen_at' => 'datetime',
    ];

    protected $hidden = ['token', 'signature', 'snapshot', 'fields'];

    protected $appends = ['status_label'];

    // فیلدهای قابل ویرایش قرارداد (کلید => برچسب)؛ بقیه اطلاعات از اتوماسیون و مشتری خوانده می‌شود
    public static function fieldLabels(): array
    {
        return [
            'contract_number' => 'شماره قرارداد',
            'contract_date' => 'تاریخ قرارداد',
            'project_address' => 'نشانی پروژه',
            'plant_capacity' => 'ظرفیت نیروگاه',
            'plant_type' => 'نوع نیروگاه',
            'cheque_issuer' => 'صادرکننده چک‌ها',
            'late_penalty_percent' => 'وجه التزام تأخیر پرداخت (درصد روزانه)',
            'late_penalty_daily' => 'وجه التزام تأخیر پرداخت (تومان روزانه)',
            'execution_duration' => 'مدت اجرای پروژه',
            // مدت گارانتی پنل، اینورتر و باتری فقط در ردیف همان کالا در ماده ۳ (tech_items.warranty) وارد می‌شود
            'warranty_structure' => 'مدت گارانتی سازه و تجهیزات حفاظتی',
            'termination_grace_days' => 'مهلت فسخ پس از اعلام کتبی (روز)',
            'arbiter' => 'داور مرضی‌الطرفین',
        ];
    }

    // ستون‌های هر ردیف «ماده ۳ - مشخصات فنی و اقلام»
    const TECH_ITEM_KEYS = ['product_id', 'title', 'count', 'spec', 'brand', 'warranty'];

    // ستون‌های هر ردیف «پیوست ۱ - جدول اقلام»: نام محصول و توضیحاتی که در صفحه قرارداد وارد می‌شود
    const APPENDIX_ITEM_KEYS = ['product_id', 'title', 'description'];

    public static function defaultFields(Automation $automation): array
    {
        $fields = array_fill_keys(array_keys(self::fieldLabels()), null);
        $fields['contract_number'] = $automation->invoice_number;
        $fields['contract_date'] = (new Verta())->format('Y/m/d');
        $fields['project_address'] = $automation->customerSurvey?->address ?: $automation->customer?->address;
        $fields['tech_items'] = [];
        $fields['appendix_items'] = [];

        return $fields;
    }

    /**
     * فیلدهای ذخیره شده با پیش‌فرض‌ها تکمیل می‌شوند.
     * اقلام ماده ۳ همیشه با محصولات پیش فاکتور هم‌گام است: محصول جدید اضافه، محصول حذف شده برداشته و
     * تعداد به‌روز می‌شود؛ مشخصات وارد شده (توان، برند، گارانتی) و آیتم‌های دستی حفظ می‌شوند.
     */
    public function resolvedFields(): array
    {
        $saved = $this->fields ?? [];
        $values = array_filter(\Illuminate\Support\Arr::except($saved, ['tech_items', 'appendix_items']), fn($v) => $v !== null && $v !== '');
        $fields = array_merge(self::defaultFields($this->automation), $values);
        $fields['tech_items'] = $this->syncTechItems($saved['tech_items'] ?? []);
        $fields['appendix_items'] = $this->syncAppendixItems($saved['appendix_items'] ?? []);

        return $fields;
    }

    // اقلام فاکتور که در جدول پیوست ۱ می‌آیند (خدمت هزینه‌ی قدیمی با مبلغ صفر نمی‌آید)
    private function invoiceOrders()
    {
        return $this->automation->orders()->with('product')->get()
            ->reject(fn($o) => $o->product?->isCostService() && (float)$o->price == 0)
            ->values();
    }

    /**
     * ردیف‌های پیوست ۱ همیشه با اقلام فاکتور هم‌گام است؛ توضیحات وارد شده برای هر محصول حفظ می‌شود.
     */
    private function syncAppendixItems(array $savedItems): array
    {
        $savedByProduct = collect($savedItems)->filter(fn($i) => is_array($i) && !empty($i['product_id']))->keyBy('product_id');

        return $this->invoiceOrders()->map(fn($order) => [
            'product_id' => $order->product_id,
            'title' => $order->product?->name,
            'description' => $savedByProduct->get($order->product_id)['description'] ?? null,
        ])->all();
    }

    // پاک‌سازی ردیف‌های ارسالی پیوست ۱؛ فقط توضیحات هر محصول ذخیره می‌شود
    public static function sanitizeAppendixItems($items): array
    {
        return collect(is_array($items) ? $items : [])
            ->filter(fn($i) => is_array($i) && !empty($i['product_id']))
            ->map(fn($i) => [
                'product_id' => $i['product_id'],
                'description' => is_string($i['description'] ?? null) ? trim($i['description']) : null,
            ])
            ->values()
            ->all();
    }

    private function syncTechItems(array $savedItems): array
    {
        $orders = $this->automation->orders()->with('product')->get();
        $savedByProduct = collect($savedItems)->filter(fn($i) => !empty($i['product_id']))->keyBy('product_id');

        $items = [];
        foreach ($orders as $order) {
            $saved = $savedByProduct->get($order->product_id, []);
            $items[] = [
                'product_id' => $order->product_id,
                'title' => $saved['title'] ?? $order->product?->name,
                'count' => (float)$order->count,
                'spec' => $saved['spec'] ?? $order->product?->technical,
                'brand' => $saved['brand'] ?? null,
                'warranty' => $saved['warranty'] ?? null,
            ];
        }

        // آیتم‌هایی که دستی به ماده ۳ اضافه شده‌اند
        foreach ($savedItems as $item) {
            if (empty($item['product_id']))
                $items[] = array_merge(array_fill_keys(self::TECH_ITEM_KEYS, null), $item);
        }

        return $items;
    }

    // پاک‌سازی اقلام ارسالی ماده ۳؛ ردیف بدون عنوان حذف می‌شود
    public static function sanitizeTechItems($items): array
    {
        return collect(is_array($items) ? $items : [])
            ->filter(fn($i) => is_array($i))
            ->map(fn($i) => collect($i)->only(self::TECH_ITEM_KEYS)
                ->map(fn($v) => is_string($v) ? trim($v) : $v)
                ->all())
            ->filter(fn($i) => !empty($i['title']) || !empty($i['product_id']))
            ->values()
            ->all();
    }

    /**
     * داده کامل قرارداد (فیلدهای دستی + اطلاعات مشتری، اقلام، مبلغ و پرداخت‌ها از اتوماسیون).
     * در لحظه تایید ادمین در snapshot ذخیره می‌شود تا متن امضا شده بعداً تغییر نکند.
     */
    public function buildData(): array
    {
        $automation = $this->automation()->with(['customer', 'orders.product', 'payments', 'cheques'])->first();
        $customer = $automation->customer;
        $total = (float)$automation->final_price;
        $prepayment = (float)$automation->payments->sum('amount');
        $jalali = fn($date) => $date ? (new Verta($date))->format('Y/m/d') : null;

        $fields = $this->resolvedFields();

        return [
            'template_version' => 1,
            'fields' => $fields,
            'employer' => [
                'name' => $customer?->fullName,
                'national_code' => $customer?->national_code,
                'phone' => $customer?->contact_number,
                'address' => $customer?->address,
            ],
            // جدول پیوست ۱: فقط نام محصول و توضیحات؛ مبلغ نهایی فاکتور پایین جدول می‌آید
            'items' => collect($fields['appendix_items'])->map(fn($i) => [
                'title' => $i['title'],
                'description' => $i['description'],
            ])->all(),
            'total' => $total,
            'total_words' => PersianNumber::toWords($total) . ' تومان',
            'prepayment' => $prepayment,
            'remaining' => max($total - $prepayment, 0),
            'payments' => $automation->payments->map(fn($p) => [
                'method' => $p->method,
                'amount' => (float)$p->amount,
                'deposit_account' => $p->deposit_account,
                'date' => $jalali($p->date),
            ])->values()->all(),
            'cheques' => $automation->cheques->map(fn($c) => [
                'bank' => $c->bank_name,
                'number' => $c->number,
                'due_date' => $jalali($c->due_date),
                'amount' => (float)$c->amount,
            ])->values()->all(),
            'cheques_total' => (float)$automation->cheques->sum('amount'),
            'amendment' => $this->amendmentData($total),
        ];
    }

    /**
     * اطلاعات اصلاحیه برای متن قرارداد: شماره‌ی اصلاحیه، علت و مقایسه‌ی مبلغ با آخرین نسخه‌ی امضا شده (افزایش / کاهش).
     * برای قرارداد اصلی (revision = 0) null است.
     */
    private function amendmentData(float $total): ?array
    {
        if (!$this->revision)
            return null;

        $previous = $this->revisions()->where('revision', $this->revision - 1)->first();
        $previousTotal = (float)($previous?->snapshot['total'] ?? 0);
        $difference = $total - $previousTotal;

        return [
            'number' => $this->revision,
            'reason' => $this->amendment_reason,
            'date' => (new Verta())->format('Y/m/d'),
            'previous_revision' => $previous?->revision,
            'previous_signed_at' => $previous?->signed_at ? (new Verta($previous->signed_at))->format('Y/m/d') : null,
            'previous_total' => $previousTotal,
            'difference' => $difference,
            'difference_type' => $difference > 0 ? 'increase' : ($difference < 0 ? 'decrease' : 'none'),
            'difference_words' => $difference ? PersianNumber::toWords(abs($difference)) . ' تومان' : null,
        ];
    }

    // تغییر قرارداد یا فاکتور پس از تایید (و پیش از امضا) نیازمند بازبینی و تایید مجدد ادمین است
    public function invalidateApproval(): void
    {
        if ($this->status === self::APPROVED)
            $this->update(['status' => self::DRAFT, 'snapshot' => null]);
    }

    /**
     * آیا مفاد مالی و اقلام فعلی فاکتور با متنی که مشتری امضا کرده فرق دارد؟
     * (مبلغ کل، اقلام، مشخصات اقلام ماده ۳، پیش‌پرداخت‌ها و چک‌ها)
     */
    public function signedContentDiffers(): bool
    {
        if ($this->status !== self::SIGNED || !$this->snapshot)
            return false;

        // فقط مفاد اصلی مقایسه می‌شود (نه ساختار ذخیره‌سازی که در نسخه‌های قدیمی snapshot متفاوت است)
        $rows = fn($list, array $keys, array $amountKeys) => collect(is_array($list) ? $list : [])
            ->map(fn($row) => collect($keys)->mapWithKeys(fn($k) => [
                $k => in_array($k, $amountKeys, true) ? (float)($row[$k] ?? 0) : (filled($row[$k] ?? null) ? (string)$row[$k] : null),
            ])->all())
            ->values()->all();
        $pick = fn(array $data) => [
            'total' => (float)($data['total'] ?? 0),
            'item_titles' => collect($data['items'] ?? [])->pluck('title')->values()->all(),
            'tech_items' => $rows($data['fields']['tech_items'] ?? [], ['title', 'count'], ['count']),
            'payments' => $rows($data['payments'] ?? [], ['method', 'amount', 'date'], ['amount']),
            'cheques' => $rows($data['cheques'] ?? [], ['bank', 'number', 'due_date', 'amount'], ['amount']),
        ];

        return json_encode($pick($this->buildData())) !== json_encode($pick($this->snapshot));
    }

    /**
     * باز کردن اصلاحیه روی قرارداد امضا شده (افزایش / کاهش):
     * نسخه‌ی امضا شده با امضای مشتری بایگانی می‌شود و قرارداد با شماره‌ی اصلاحیه‌ی بعدی به پیش‌نویس برمی‌گردد
     * تا پس از ویرایش، تایید ادمین و ارسال لینک، دوباره توسط مشتری امضا شود. لینک قرارداد (token) ثابت می‌ماند.
     */
    public function reopenForAmendment(?string $reason = null): bool
    {
        if ($this->status !== self::SIGNED)
            return false;

        DB::transaction(function () use ($reason) {
            $this->revisions()->create([
                'revision' => $this->revision,
                'snapshot' => $this->snapshot,
                'amendment_reason' => $this->amendment_reason,
                'approved_by' => $this->approved_by,
                'approved_at' => $this->approved_at,
                'signer_name' => $this->signer_name,
                'signature' => $this->signature,
                'signer_ip' => $this->signer_ip,
                'signed_at' => $this->signed_at,
                'archived_by' => auth()->id(),
            ]);

            $this->update([
                'status' => self::DRAFT,
                'revision' => $this->revision + 1,
                'amendment_reason' => filled($reason) ? trim($reason) : null,
                'snapshot' => null,
                'approved_by' => null,
                'approved_at' => null,
                'sms_sent' => false,
                'sent_at' => null,
                'viewed_at' => null,
                'signer_name' => null,
                'signature' => null,
                'signer_ip' => null,
                'signed_at' => null,
                'signed_seen_at' => null,
            ]);
        });

        return true;
    }

    // عنوان نسخه برای پیامک‌ها و سوابق: «قرارداد» یا «اصلاحیه شماره n قرارداد»
    public function documentTitle(): string
    {
        return $this->revision ? 'اصلاحیه شماره ' . PersianNumber::digits($this->revision) . ' قرارداد' : 'قرارداد';
    }

    public static function generateToken(): string
    {
        do {
            $token = Str::random(40);
        } while (self::where('token', $token)->exists());

        return $token;
    }

    public function link(): ?string
    {
        return $this->token ? rtrim(config('services.frontend_url'), '/') . '/contract/' . $this->token : null;
    }

    public function getStatusLabelAttribute(): string
    {
        $label = match ($this->status) {
            self::APPROVED => 'تایید و ارسال شده برای مشتری',
            self::SIGNED => 'امضا شده توسط مشتری',
            default => 'پیش‌نویس (در انتظار تایید ادمین)',
        };

        return $this->revision ? 'اصلاحیه شماره ' . PersianNumber::digits($this->revision) . ' - ' . $label : $label;
    }

    // نسخه‌های امضا شده‌ی قبلی (قرارداد اصلی و اصلاحیه‌های پیشین)
    public function revisions()
    {
        return $this->hasMany(AutomationContractRevision::class, 'contract_id')->orderBy('revision');
    }

    public function automation()
    {
        return $this->belongsTo(Automation::class, 'automation_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
