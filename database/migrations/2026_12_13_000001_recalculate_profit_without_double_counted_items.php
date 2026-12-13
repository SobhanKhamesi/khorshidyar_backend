<?php

use App\Services\ProjectProfitService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * اقلام مصرفی دیگر دو بار از سود کم نمی‌شوند: کالاهایی که نصاب مصرف آن‌ها را اعلام کرده از قیمت خرید پیش فاکتور
 * کنار گذاشته می‌شوند و اقلام پیش‌نیاز در سود و زیان حساب نمی‌شوند. سود ذخیره شده‌ی همه‌ی سرویس‌ها دوباره محاسبه می‌شود.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::table('installation_services')->pluck('id')
            ->each(fn($id) => ProjectProfitService::refreshById($id));
    }

    public function down(): void
    {
        // فقط محاسبه‌ی مجدد داده است؛ ساختاری برای بازگرداندن وجود ندارد
    }
};
