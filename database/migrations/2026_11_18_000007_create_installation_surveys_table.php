<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نظرسنجی تکمیل پروژه (سرویس نصب)؛ پس از تکمیل نهایی نصب، لینک آن برای مشتری پیامک می‌شود.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('installation_surveys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_service_id')->unique()->constrained('installation_services')->cascadeOnDelete();
            $table->string('token', 64)->unique()->comment('توکن دسترسی عمومی مشتری به صفحه نظرسنجی');
            $table->date('installation_date')->nullable()->comment('تاریخ نصبی که در سوال از مشتری پرسیده می‌شود');
            $table->boolean('is_completed')->nullable()->comment('پاسخ مشتری: آیا نصب در تاریخ ذکر شده تکمیل شده است؟');
            $table->decimal('rating', 2, 1)->nullable()->comment('امتیاز 1 تا 5');
            $table->text('feedback')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('sms_sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_surveys');
    }
};
