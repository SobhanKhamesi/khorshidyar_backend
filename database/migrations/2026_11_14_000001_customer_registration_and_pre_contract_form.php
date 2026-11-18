<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ۱) صفحه ثبت نام عمومی مشتری (لینک ثابت): هر ثبت نام یک سرنخ می‌سازد و پاسخ‌هایش در customer_registrations ذخیره می‌شود.
 *    سرنخی که خود مشتری ثبت کرده «ثبت کننده» ندارد، پس customers.user_id می‌تواند خالی باشد.
 * ۲) فرم اولیه اتوماسیون (فرم درخواست بازدید و پیش‌قرارداد اولیه): ستون‌های جدید فرم بازدید «ثبت شده از مشتری».
 *    ستون‌های قبلی (شناسه قبض، سن بنا، ...) برای فرم‌های قدیمی باقی می‌مانند.
 */
return new class extends Migration {
    public function up(): void
    {
        // فقط ستون nullable می‌شود؛ کلید خارجی دست نمی‌خورد
        DB::statement('ALTER TABLE customers MODIFY user_id CHAR(36) NULL');

        Schema::create('customer_registrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->json('answers')->comment('پاسخ‌های فرم ثبت نام');
            $table->boolean('is_new_customer')->default(true)->comment('سرنخ جدید ساخته شد یا شماره قبلاً ثبت شده بود');
            $table->timestamp('seen_at')->nullable()->comment('زمان مشاهده در لیست سرنخ ها');
            $table->timestamps();
        });

        Schema::table('automation_customer_surveys', function (Blueprint $table) {
            $table->string('city', 100)->nullable()->after('national_code')->comment('شهر / روستا');
            $table->json('request_types')->nullable()->comment('نوع درخواست');
            $table->unsignedSmallInteger('water_cooler_count')->nullable()->comment('تعداد کولر آبی');
            $table->unsignedSmallInteger('gas_cooler_count')->nullable()->comment('تعداد کولر گازی');
            $table->string('fridge', 100)->nullable()->comment('یخچال / فریزر');
            $table->string('water_pump', 100)->nullable()->comment('پمپ آب');
            $table->string('lighting', 100)->nullable()->comment('روشنایی');
            $table->string('other_consumers')->nullable()->comment('سایر مصرف کننده ها');
            $table->string('capacity', 50)->nullable()->comment('ظرفیت موردنظر');
            $table->text('description')->nullable()->comment('توضیحات تکمیلی مشتری');
            $table->json('bill_images')->nullable()->comment('تصویر قبض برق / کنتور (data URL)');
            $table->string('signer_name', 100)->nullable()->comment('نام متقاضی (تاییدیه)');
            $table->longText('signature')->nullable()->comment('امضای متقاضی (data URL)');
            $table->timestamp('agreed_at')->nullable()->comment('زمان تایید متقاضی');
        });
    }

    public function down(): void
    {
        Schema::table('automation_customer_surveys', function (Blueprint $table) {
            $table->dropColumn([
                'city', 'request_types', 'water_cooler_count', 'gas_cooler_count', 'fridge', 'water_pump', 'lighting',
                'other_consumers', 'capacity', 'description', 'bill_images', 'signer_name', 'signature', 'agreed_at',
            ]);
        });

        Schema::dropIfExists('customer_registrations');
        // customers.user_id عمداً به حالت اجباری برنمی‌گردد (سرنخ‌های ثبت نام آنلاین ثبت کننده ندارند)
    }
};
