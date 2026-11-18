<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * محل ذخیره و آدرس فایل‌های آپلودی فرم بازدید.
 *
 * اگر WEB_ROOT_PATH در .env تنظیم شده باشد فایل‌ها در ریشه‌ی سایت ذخیره می‌شوند؛
 * در غیر این صورت (مثل بقیه‌ی آپلودها) در پوشه‌ی public همین بک‌اند.
 * قبلاً با خالی بودن WEB_ROOT_PATH مسیر به "/assets/..." (ریشه‌ی سرور) می‌رسید و
 * mkdir با خطای Permission denied متوقف می‌شد.
 */
class WebRoot
{
    private static function usesWebRoot(): bool
    {
        return (string)config('webroot.path') !== '';
    }

    /** مسیر فیزیکی یک پوشه (نسبت به ریشه) */
    public static function path(string $relative = ''): string
    {
        $base = self::usesWebRoot() ? rtrim(config('webroot.path'), '/\\') : public_path();

        return $relative === '' ? $base : $base . DIRECTORY_SEPARATOR . ltrim($relative, '/\\');
    }

    /** آدرس عمومی یک فایل ذخیره شده (مسیر نسبی مثل assets/panel_photos/x.jpg) */
    public static function url(string $relative): string
    {
        $base = self::usesWebRoot() ? rtrim((string)config('webroot.url'), '/') : rtrim(asset(''), '/');

        return $base . '/' . ltrim($relative, '/');
    }

    /** ذخیره‌ی فایل در پوشه‌ی داده شده و برگرداندن مسیر نسبی آن */
    public static function store(UploadedFile $file, string $directory, string $fileName): string
    {
        $destination = self::path($directory);
        if (!is_dir($destination) && !@mkdir($destination, 0755, true) && !is_dir($destination))
            abort(500, 'امکان ایجاد پوشه‌ی ذخیره‌ی تصاویر وجود ندارد؛ دسترسی نوشتن روی ' . $directory . ' را بررسی کنید');

        $file->move($destination, $fileName);

        return trim($directory, '/') . '/' . $fileName;
    }
}
