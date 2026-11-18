<?php

namespace App\Http\Controllers\API;

use App\Support\Access;
use App\Http\Controllers\API\Contracts\ApiController;
use App\Http\Controllers\API\Contracts\ApiHelper;
use App\Models\Automation;
use App\Models\Customer;
use App\Models\InstallationService;
use App\Models\Referrer;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ReferrerController extends Controller
{
    private ApiController $apiController;
    private ApiHelper $apiHelper;

    public function __construct(ApiController $apiController, ApiHelper $apiHelper)
    {
        $this->apiController = $apiController;
        $this->apiHelper = $apiHelper;
    }

    public function index()
    {
        Access::ensureSales();
        $referrers = Referrer::all();
        return $this->apiController->respondData($referrers);
    }

    public function store(Request $request)
    {
        Access::ensureSales();
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $referrer = Referrer::create($request->only('name', 'description'));

        if ($referrer and $referrer instanceof Referrer) {
            return $this->apiController->respondCreated();
        } else {
            return $this->apiController->respondInternalError();
        }
    }

    public function update(Referrer $referrer, Request $request)
    {
        Access::ensureSales();
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);
        $update = $referrer->update($request->only('name', 'description'));

        if ($update) {
            return $this->apiController->respondUpdated();
        } else {
            return $this->apiController->respondInternalError();
        }
    }

    public function destroy(Referrer $referrer)
    {
        Access::ensureCan('sales.delete');
        // درصد پروژه‌های قبلی روی خود پروژه ثبت شده و دست نمی‌خورد
        Customer::where("referrer_id", $referrer->id)->update(['referrer_id' => null, 'referrer_percent' => null]);
        if ($referrer->delete()) {
            return $this->apiController->respondDeleted();
        } else {
            return $this->apiController->respondInternalError();
        }
    }

    /**
     * معرفی‌شدگان یک معرف به همراه مجموع خرید موفق و مجموع دریافتی معرف از پروژه‌های هر کدام.
     */
    public function introduces(Referrer $referrer)
    {
        Access::ensureSales();
        $data = Customer::withStats()->where("referrer_id", $referrer->id)
            ->tap(fn($q) => Access::scopeCustomers($q))
            ->orderByDesc('created_at')->get();

        // سهم معرف فقط از پروژه‌هایی که سرویس نصبشان تکمیل نهایی شده و از سود نهایی محاسبه شده است
        $incomes = DB::table('automations')
            ->join('installation_services', 'installation_services.automation_id', '=', 'automations.id')
            ->whereIn('automations.customer_id', $data->pluck('id'))
            ->where('automations.status', Automation::SUCCESS)
            ->whereNotNull('automations.referrer_percent')
            ->where('installation_services.stage', InstallationService::STAGE_COMPLETED)
            ->groupBy('automations.customer_id')
            ->selectRaw('automations.customer_id, count(distinct automations.id) as projects_count, sum(coalesce(installation_services.referrer_amount, 0)) as income')
            ->get()
            ->keyBy('customer_id');

        // سهم معرف (مبلغ) فقط برای مدیر
        $canSeeProfit = Access::canSeeProfit();
        foreach ($data as $customer) {
            $customer->setAttribute('referrer_income', $canSeeProfit ? (int)($incomes[$customer->id]->income ?? 0) : null);
            $customer->setAttribute('referrer_projects_count', (int)($incomes[$customer->id]->projects_count ?? 0));
        }

        return $this->apiController->respondData($data);
    }

    /**
     * پروژه‌های موفق یک معرفی‌شده با درصد و دریافتی معرف از هر پروژه.
     * درصد هر پروژه همان مقداری است که روی خود پروژه ثبت شده (تغییر درصد مشتری روی پروژه‌های قبلی اثری ندارد).
     */
    public function introducesDetails(Customer $customer)
    {
        Access::ensureCustomer($customer);
        $automations = Automation::query()
            ->withoutEagerLoads()
            ->where("customer_id", $customer->id)
            ->where("status", Automation::SUCCESS)
            ->orderByDesc('created_at')
            ->get(['id', 'invoice_number', 'final_price', 'referrer_percent', 'created_at']);

        $data = [];
        foreach ($automations as $automation)
            $data[] = [
                "id" => $automation->id,
                "invoice_number" => $automation->invoice_number,
                "purchase_amount" => $automation->final_price,
                "purchase_introducer_percent" => $automation->referrer_percent,
                // سهم معرف (مبلغ) فقط برای مدیر
                "purchase_introducer_income" => Access::canSeeProfit() ? $automation->referrer_income : null,
                "purchase_jalali_date" => $automation->jalali_date,
            ];

        return $this->apiController->respondData($data);
    }

    /**
     * ویرایش درصد معرف یک سرنخ/مشتری. فقط برای پروژه‌هایی که از این به بعد ساخته می‌شوند اعمال می‌شود.
     */
    public function updatePercent(Customer $customer, Request $request)
    {
        Access::ensureCustomer($customer);
        if (!$customer->referrer_id)
            return $this->apiController->respondError('برای این سرنخ/مشتری معرفی ثبت نشده است');

        $percent = $this->apiHelper->referrerPercent($request);
        if ($percent === null)
            return $this->apiController->respondError('درصد معرف را وارد نمایید');

        $customer->update(['referrer_percent' => $percent]);

        return $this->apiController->respondUpdated(
            'درصد معرف ویرایش شد و برای پروژه‌های جدید اعمال می‌شود',
            ['referrer_percent' => $percent]
        );
    }
}
