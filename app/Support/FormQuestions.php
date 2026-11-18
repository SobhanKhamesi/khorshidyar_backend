<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ابزار مشترک فرم‌های عمومی سوال‌محور (فرم ثبت نام مشتری و فرم اولیه اتوماسیون).
 * هر سوال: key, type, title و به‌صورت اختیاری required (پیش‌فرض true), options, max, label, suffix, placeholder
 * و depends_on (کلید یک سوال عددی؛ سوال فقط وقتی آن مقدار بزرگتر از صفر باشد نمایش داده می‌شود و اجباری است)
 * انواع: text, national_code, digits, mobile, phone, number, textarea, single, multiple
 */
class FormQuestions
{
    const NUMERIC_TYPES = ['national_code', 'digits', 'number', 'mobile', 'phone'];

    /** ارقام فارسی/عربی پاسخ‌های عددی لاتین می‌شوند (متن گزینه‌ها مثل «از ۶ تا ۱۰ سال» دست نمی‌خورد) */
    public static function normalize(Request $request, array $questions): void
    {
        $numeric = collect($questions)->whereIn('type', self::NUMERIC_TYPES)->pluck('key')->all();
        $request->merge(collect($request->only($numeric))
            ->map(fn($v) => is_string($v) ? self::latinDigits(trim($v)) : $v)->all());
    }

    public static function rules(array $questions): array
    {
        $rules = [];
        foreach ($questions as $q) {
            // depends_on: سوال فقط وقتی مقدار سوال عددی دیگر بزرگتر از صفر است اجباری است (مثل ظرفیت کولر)
            $presence = isset($q['depends_on'])
                ? ['nullable', Rule::requiredIf(fn() => (float)self::latinDigits((string)request()->input($q['depends_on'])) > 0)]
                : [($q['required'] ?? true) ? 'required' : 'nullable'];
            $rules[$q['key']] = array_merge($presence, match ($q['type']) {
                'text' => ['string', 'max:' . ($q['maxlength'] ?? 100)],
                'national_code' => ['digits:10'],
                'digits' => ['digits_between:5,20'],
                'textarea' => ['string', 'max:1000'],
                'number' => ['numeric', 'min:0', 'max:' . ($q['maxvalue'] ?? 2000000000)],
                'single' => [Rule::in($q['options'])],
                'multiple' => ['array', ($q['required'] ?? true) ? 'min:1' : 'min:0', 'max:' . ($q['max'] ?? count($q['options']))],
                'mobile' => ['regex:/^09\d{9}$/'],
                'phone' => ['regex:/^0\d{7,10}$/'],
            });
            if ($q['type'] === 'multiple')
                $rules[$q['key'] . '.*'] = [Rule::in($q['options'])];
        }

        return $rules;
    }

    public static function messages(array $questions): array
    {
        $messages = [];
        foreach ($questions as $q) {
            $title = $q['label'] ?? $q['title'];
            $messages[$q['key'] . '.required'] = 'لطفاً «' . $title . '» را تکمیل کنید';
            $messages[$q['key'] . '.max'] = match ($q['type']) {
                'multiple' => 'حداکثر ' . ($q['max'] ?? count($q['options'] ?? [])) . ' گزینه برای «' . $title . '» انتخاب کنید',
                'number' => '«' . $title . '» بیش از حد مجاز است',
                default => '«' . $title . '» بیش از حد طولانی است',
            };
            $messages[$q['key'] . '.numeric'] = '«' . $title . '» را به عدد وارد کنید';
            $messages[$q['key'] . '.digits_between'] = '«' . $title . '» معتبر نیست';
            $messages[$q['key'] . '.in'] = 'گزینه انتخاب شده برای «' . $title . '» معتبر نیست';
        }

        return $messages + [
                'national_code.digits' => 'کد ملی باید ۱۰ رقم باشد',
                'mobile.regex' => 'شماره تماس معتبر نیست (مانند ۰۹۱۲۳۴۵۶۷۸۹)',
            ];
    }

    public static function latinDigits(string $value): string
    {
        return strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    /** پاسخ‌ها به‌صورت «عنوان سوال / مقدار» برای نمایش */
    public static function rows(array $questions, callable $value): array
    {
        $rows = [];
        foreach ($questions as $q) {
            $v = $value($q['key']);
            if (is_array($v))
                $v = implode('، ', $v);
            if ($q['type'] === 'number' && $v !== null && $v !== '')
                $v = rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
            if (isset($q['suffix']) && $v !== null && $v !== '')
                $v .= ' ' . $q['suffix'];
            $rows[] = ['key' => $q['key'], 'title' => $q['label'] ?? $q['title'], 'value' => $v === '' ? null : $v];
        }

        return $rows;
    }
}
