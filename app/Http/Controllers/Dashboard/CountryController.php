<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** super admin only (the route group carries EnsureSuperAdmin) */
class CountryController extends Controller
{
    private const AUDIT_FIELDS = ['name_ar', 'name_en', 'iso2', 'phone_code', 'phone_length', 'currency_code', 'currency_name_ar', 'currency_symbol', 'timezone', 'is_active', 'sort'];

    public function index(): View
    {
        $countries = Country::query()->withCount('users')->orderBy('sort')->orderBy('name_ar')->get();

        return view('dashboard.countries.index', compact('countries'));
    }

    public function create(): View
    {
        return view('dashboard.countries.form', ['country' => new Country(['is_active' => true, 'sort' => (int) Country::max('sort') + 1]), 'timezones' => \DateTimeZone::listIdentifiers()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $country = Country::create($this->validated($request));
        AuditLog::record($request->user(), 'country.created', $country, null, $this->snapshot($country));

        return redirect()->route('dashboard.countries.index')->with('status', 'اتضافت الدولة: '.$country->name_ar);
    }

    public function edit(Country $country): View
    {
        $country->loadCount('users');

        return view('dashboard.countries.form', ['country' => $country, 'timezones' => \DateTimeZone::listIdentifiers()]);
    }

    public function update(Request $request, Country $country): RedirectResponse
    {
        $data = $this->validated($request, $country);
        $before = $this->snapshot($country);

        // switching off goes through the confirmation page (it shows how many users the country has)
        $deactivating = $country->is_active && ! $data['is_active'];
        if ($deactivating) {
            $data['is_active'] = true;
        }

        $country->update($data);
        AuditLog::record($request->user(), 'country.updated', $country, $before, $this->snapshot($country));

        if ($deactivating) {
            return redirect()->route('dashboard.countries.deactivate', $country);
        }

        return redirect()->route('dashboard.countries.index')->with('status', 'اتحفظت التعديلات: '.$country->name_ar);
    }

    /** the confirmation page: shows how many users the country has before it is turned off */
    public function confirmDeactivate(Country $country): View|RedirectResponse
    {
        if (! $country->is_active) {
            return redirect()->route('dashboard.countries.index');
        }
        $country->loadCount('users');

        return view('dashboard.countries.deactivate', compact('country'));
    }

    public function deactivate(Request $request, Country $country): RedirectResponse
    {
        $country->loadCount('users');
        $before = $this->snapshot($country);
        $country->update(['is_active' => false]);
        AuditLog::record($request->user(), 'country.deactivated', $country, $before, $this->snapshot($country) + ['users' => $country->users_count]);

        return redirect()->route('dashboard.countries.index')->with('status', 'اتعطّلت الدولة: '.$country->name_ar);
    }

    public function activate(Request $request, Country $country): RedirectResponse
    {
        $before = $this->snapshot($country);
        $country->update(['is_active' => true]);
        AuditLog::record($request->user(), 'country.activated', $country, $before, $this->snapshot($country));

        return redirect()->route('dashboard.countries.index')->with('status', 'اتفعّلت الدولة: '.$country->name_ar);
    }

    private function validated(Request $request, ?Country $country = null): array
    {
        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:80'],
            'name_en' => ['required', 'string', 'max:80'],
            'iso2' => ['required', 'regex:/^[A-Z]{2}$/', Rule::unique('countries', 'iso2')->ignore($country)],
            'phone_code' => ['required', 'regex:/^\+[0-9]{1,6}$/'],
            'phone_length' => ['nullable', 'integer', 'min:4', 'max:15'],
            'currency_code' => ['required', 'regex:/^[A-Z]{3}$/'],
            'currency_name_ar' => ['required', 'string', 'max:60'],
            'currency_symbol' => ['required', 'string', 'max:12'],
            'timezone' => ['required', 'timezone'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ], [], [
            'name_ar' => 'الاسم بالعربي', 'name_en' => 'الاسم بالإنجليزي', 'iso2' => 'كود الدولة (ISO)',
            'phone_code' => 'كود الموبايل', 'phone_length' => 'طول رقم الموبايل', 'currency_code' => 'كود العملة', 'currency_name_ar' => 'اسم العملة',
            'currency_symbol' => 'رمز العملة', 'timezone' => 'المنطقة الزمنية', 'sort' => 'الترتيب',
        ]);

        $data['is_active'] = $request->boolean('is_active');
        $data['sort'] = (int) ($data['sort'] ?? 0);

        return $data;
    }

    private function snapshot(Country $country): array
    {
        return $country->only(self::AUDIT_FIELDS);
    }
}
