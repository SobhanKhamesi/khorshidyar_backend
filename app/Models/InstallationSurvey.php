<?php

namespace App\Models;

use Hekmatinasser\Verta\Verta;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * نظرسنجی تکمیل پروژه‌ی سرویس نصب (مشابه نظرسنجی خدمات پس از فروش + سوال تکمیل نصب در تاریخ نصب).
 */
class InstallationSurvey extends Model
{
    use HasUuids;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'installation_service_id',
        'token',
        'installation_date',
        'is_completed',
        'rating',
        'feedback',
        'submitted_at',
        'seen_at',
        'sms_sent_at',
    ];

    // عنوان قالب پیامک در تنظیمات پیامک؛ {link} با لینک صفحه نظرسنجی جایگزین می‌شود
    const SMS_TEMPLATE_TITLE = 'نظرسنجی سرویس نصب';

    const DEFAULT_SMS_TEXT = "نصب نیروگاه خورشیدی شما به پایان رسید.\n"
        . "لطفاً با ثبت نظر خود درباره‌ی تکمیل پروژه، ما را در بهبود خدمات یاری کنید.\n\n"
        . "لینک صفحه نظرسنجی:\n"
        . "{link}";

    protected $casts = [
        'installation_date' => 'date:Y-m-d',
        'is_completed' => 'boolean',
        'rating' => 'decimal:1',
        'submitted_at' => 'datetime',
        'seen_at' => 'datetime',
        'sms_sent_at' => 'datetime',
    ];

    protected $hidden = ['token'];

    public $appends = ['is_submitted', 'jalali_installation_date', 'jalali_submitted_at', 'link'];

    public function installationService(): BelongsTo
    {
        return $this->belongsTo(InstallationService::class);
    }

    // نظرسنجی‌های ثبت شده‌ای که هنوز توسط مدیر دیده نشده‌اند (یادآوری و علامت منو)
    public function scopePendingReview($query)
    {
        return $query->whereNotNull('submitted_at')->whereNull('seen_at');
    }

    public function getIsSubmittedAttribute(): bool
    {
        return !is_null($this->submitted_at);
    }

    public function getJalaliInstallationDateAttribute(): ?string
    {
        return $this->installation_date ? (new Verta($this->installation_date))->format('Y/m/d') : null;
    }

    public function getJalaliSubmittedAtAttribute(): ?string
    {
        return $this->submitted_at ? (new Verta($this->submitted_at))->format('Y/m/d ساعت H:i') : null;
    }

    public function getLinkAttribute(): string
    {
        return rtrim(config('services.frontend_url'), '/') . '/installation-survey/' . $this->token;
    }

    public static function generateToken(): string
    {
        do {
            $token = Str::random(48);
        } while (self::where('token', $token)->exists());

        return $token;
    }

    /**
     * تاریخ نصب = آخرین تاریخ نوبت نصاب‌های فعال این پروژه؛ اگر نوبتی نباشد، تاریخ تکمیل نهایی.
     */
    public static function installationDateFor(InstallationService $service): ?string
    {
        $date = $service->activeAppointments()->max('date');
        if ($date)
            return substr((string)$date, 0, 10);

        return $service->completed_at?->format('Y-m-d');
    }

    public static function getOrCreateFor(InstallationService $service): self
    {
        $survey = self::firstOrCreate(
            ['installation_service_id' => $service->id],
            ['token' => self::generateToken()]
        );

        // تا وقتی مشتری پاسخ نداده، تاریخ نصب با آخرین نوبت‌ها به‌روز می‌شود
        if (!$survey->is_submitted)
            $survey->update(['installation_date' => self::installationDateFor($service)]);

        return $survey;
    }
}
