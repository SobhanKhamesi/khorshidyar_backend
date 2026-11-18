<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\API\Contracts\ApiController;
use App\Http\Controllers\Controller;
use App\Models\InstallationSurvey;
use Illuminate\Http\Request;

/**
 * صفحه‌ی عمومی (بدون ورود) نظرسنجی تکمیل پروژه‌ی سرویس نصب.
 */
class InstallationSurveyController extends Controller
{
    private ApiController $apiController;

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
    }

    public function show($token)
    {
        $survey = InstallationSurvey::with('installationService.customer')->where('token', $token)->first();

        if (!$survey)
            return $this->apiController->respondError('لینک نظرسنجی نامعتبر است یا منقضی شده است');

        $service = $survey->installationService;

        return $this->apiController->respondData([
            'is_submitted' => $survey->is_submitted,
            'rating' => $survey->rating,
            'feedback' => $survey->feedback,
            'is_completed' => $survey->is_completed,
            'submitted_at' => $survey->submitted_at,
            'installation_date' => $survey->jalali_installation_date,
            'service' => $service ? [
                'customer_name' => $service->customer?->fullName,
                'address' => $service->address,
            ] : null,
        ]);
    }

    public function submit(Request $request, $token)
    {
        $survey = InstallationSurvey::where('token', $token)->first();

        if (!$survey)
            return $this->apiController->respondError('لینک نظرسنجی نامعتبر است یا منقضی شده است');

        if ($survey->is_submitted)
            return $this->apiController->respondError('نظر شما پیش‌تر ثبت شده است');

        $this->validate($request, [
            'is_completed' => 'required|boolean',
            'rating' => 'required|numeric|min:1|max:5',
            'feedback' => 'nullable|string|max:2000',
        ], [
            'is_completed.required' => 'لطفاً مشخص کنید نصب در تاریخ ذکر شده تکمیل شده است یا خیر',
            'is_completed.boolean' => 'پاسخ تکمیل نصب نامعتبر است',
            'rating.required' => 'لطفاً امتیاز خود را انتخاب کنید',
            'rating.numeric' => 'امتیاز وارد شده نامعتبر است',
            'rating.min' => 'امتیاز باید بین ۱ تا ۵ باشد',
            'rating.max' => 'امتیاز باید بین ۱ تا ۵ باشد',
            'feedback.max' => 'متن بازخورد بیش از حد طولانی است',
        ]);

        $survey->update([
            'is_completed' => $request->boolean('is_completed'),
            'rating' => round((float)$request->input('rating'), 1),
            'feedback' => $request->input('feedback'),
            'submitted_at' => now(),
        ]);

        return $this->apiController->respondUpdated('با تشکر از شما، نظر شما با موفقیت ثبت شد', [
            'is_submitted' => true,
            'is_completed' => $survey->is_completed,
            'rating' => $survey->rating,
            'feedback' => $survey->feedback,
            'submitted_at' => $survey->submitted_at,
        ]);
    }
}
