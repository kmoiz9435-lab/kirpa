<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\CompanyService;
use App\Services\PermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Step 12 — Company / Settings page. */
class SettingsController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly CompanyService $company, private readonly PermissionService $permissions)
    {
    }

    public function index(): View
    {
        $setting = Setting::current();
        $this->authorize('viewAny', $setting);

        return view('settings.index', [
            'setting' => $setting,
            'company' => $this->company,
            'currencies' => ['PKR', 'USD', 'EUR', 'GBP', 'AED', 'SAR', 'INR'],
            'timezones' => ['Asia/Karachi', 'Asia/Dubai', 'UTC', 'Asia/Riyadh', 'Europe/London', 'America/New_York'],
            'dateFormats' => ['d M Y', 'Y-m-d', 'm/d/Y', 'd/m/Y', 'M d, Y'],
            'canManageUsers' => $this->permissions->canManageUsers(request()->user()),
            'canManageRoles' => $this->permissions->canManageRoles(request()->user()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $setting = Setting::current();
        $this->authorize('update', $setting);

        $validated = $request->validate([
            'company_name' => ['nullable', 'string', 'max:150'],
            'company_address' => ['nullable', 'string', 'max:1000'],
            'company_phone' => ['nullable', 'string', 'max:20'],
            'company_email' => ['nullable', 'email', 'max:150'],
            'company_website' => ['nullable', 'string', 'max:150'],
            'tax_registration_number' => ['nullable', 'string', 'max:100'],
            'currency' => ['required', 'string', 'max:8'],
            'date_format' => ['required', 'string', 'max:20'],
            'timezone' => ['required', 'string', 'max:50'],
            'company_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
        ]);

        // Company logo upload (optional; never overwrites unless new file)
        if ($request->hasFile('company_logo')) {
            $disk = config('products.image_disk', 'public');
            if ($setting->company_logo) Storage::disk($disk)->delete($setting->company_logo);
            $validated['company_logo'] = $request->file('company_logo')->store('settings', $disk);
        }

        // Ensure defaults
        $validated['currency'] = $validated['currency'] ?: 'PKR';
        $validated['timezone'] = $validated['timezone'] ?: 'Asia/Karachi';
        $validated['date_format'] = $validated['date_format'] ?: 'd M Y';

        $setting->update($validated);

        return redirect()->route('settings.index')->with('success', 'Company settings saved.');
    }
}
