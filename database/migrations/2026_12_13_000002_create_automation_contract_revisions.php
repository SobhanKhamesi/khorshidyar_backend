<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * اصلاحیه‌ی قرارداد امضا شده (افزایش / کاهش): نسخه‌ی امضا شده‌ی قبلی با امضای مشتری بایگانی می‌شود و
 * قرارداد با شماره‌ی اصلاحیه‌ی جدید دوباره به پیش‌نویس، تایید ادمین و امضای مجدد مشتری می‌رود.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('automation_contracts', function (Blueprint $table) {
            $table->unsignedSmallInteger('revision')->default(0)->after('status')
                ->comment('شماره اصلاحیه؛ ۰ = قرارداد اصلی');
            $table->text('amendment_reason')->nullable()->after('revision')->comment('علت اصلاحیه‌ی جاری');
        });

        Schema::create('automation_contract_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contract_id')->constrained('automation_contracts')->cascadeOnDelete();
            $table->unsignedSmallInteger('revision')->comment('شماره نسخه‌ی بایگانی شده؛ ۰ = قرارداد اصلی');
            $table->json('snapshot')->comment('متن امضا شده‌ی این نسخه');
            $table->text('amendment_reason')->nullable()->comment('علت اصلاحیه‌ی این نسخه (برای نسخه‌ی ۰ خالی)');
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('signer_name', 100)->nullable();
            $table->longText('signature')->nullable();
            $table->string('signer_ip', 45)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->foreignUuid('archived_by')->nullable()->constrained('users')->nullOnDelete()
                ->comment('کاربری که اصلاحیه‌ی بعدی را باز کرد');
            $table->timestamps();

            $table->unique(['contract_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_contract_revisions');
        Schema::table('automation_contracts', fn(Blueprint $table) => $table->dropColumn(['revision', 'amendment_reason']));
    }
};
