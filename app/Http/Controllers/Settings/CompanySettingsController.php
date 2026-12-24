<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Services\Branding\LogoColorExtractor;
use Sledeci\KenyaTax\Services\EtimsService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class CompanySettingsController extends Controller
{
    /**
     * 
     */
    public function edit()
    {
        $settings = CompanySetting::current();

        return Inertia::render('settings/company', [
            'settings' => array_merge($settings->toArray(), [
                'logo_url' => $settings->logoUrl(),
                'has_paystack_secret' => filled($settings->paystack_secret_key),
                'paystack_webhook_url' => route('webhooks.paystack'),
            ]),
        ]);
    }
 
    public function update(Request $request)
    {
        $data = $request->validate([
            // Identity
            'company_name'    => 'nullable|string|max:255',
            'company_email'   => 'nullable|email|max:255',
            'company_phone'   => 'nullable|string|max:50',
            'company_address' => 'nullable|string|max:500',
            'company_city'    => 'nullable|string|max:100',
            'company_country' => 'nullable|string|size:2',

            // Branding / Theme
            'theme_from_logo' => 'boolean',
            'brand_primary'   => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand_secondary' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand_accent'    => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
 
            // Tax / KRA
            'kra_pin'          => ['nullable', 'string', 'max:20', 'regex:/^[A-Z]\d{9}[A-Z]$/'],
            'kra_branch_name'  => 'nullable|string|max:100',
            'kra_branch_id'    => 'nullable|string|max:10',
            'vat_number'       => 'nullable|string|max:50',
            'default_vat_rate' => 'nullable|numeric|min:0|max:100',
            'vat_registered'   => 'boolean',
 
            // eTIMS
            'etims_enabled'         => 'boolean',
            'etims_environment'     => 'in:sandbox,production',
            'etims_device_serial'   => 'nullable|string|max:100',
            'etims_branch_id'       => 'nullable|string|max:10',
            'etims_taxpayer_pin'    => ['nullable', 'string', 'max:20', 'regex:/^[A-Z]\d{9}[A-Z]$/'],
            'etims_auto_submit'     => 'boolean',
            'etims_invoice_prefix'  => 'nullable|string|max:10',
 
            // Payment details
            'bank_name'         => 'nullable|string|max:100',
            'bank_branch'       => 'nullable|string|max:100',
            'bank_account_name' => 'nullable|string|max:150',
            'bank_account_no'   => 'nullable|string|max:50',
            'bank_swift'        => 'nullable|string|max:20',
            'mpesa_paybill'     => 'nullable|string|max:20',
            'mpesa_account'     => 'nullable|string|max:50',
            'mpesa_till'        => 'nullable|string|max:20',

            // Paystack
            'paystack_enabled'    => 'boolean',
            'paystack_public_key' => ['nullable', 'string', 'max:255', 'regex:/^pk_(test|live)_/'],
            'paystack_secret_key' => ['nullable', 'string', 'max:255', 'regex:/^sk_(test|live)_/'],

            // Financial
            'default_currency'  => 'nullable|string|size:3',
            'fiscal_year_start' => ['nullable', 'string', 'regex:/^(0[1-9]|1[0-2])-01$/'],
 
            // Maker-checker
            'maker_checker_enabled'         => 'boolean',
            'maker_checker_tenders'         => 'boolean',
            'maker_checker_rfp'             => 'boolean',
            'maker_checker_invoices'        => 'boolean',
            'maker_checker_purchase_orders' => 'boolean',
            'maker_checker_min_approvals'   => 'nullable|integer|min:1|max:10',
            'maker_checker_approver_roles'  => 'nullable|array',
            'maker_checker_approver_roles.*'=> 'string',
 
            // Notifications
            'notify_on_approval_request' => 'boolean',
            'notify_on_approval_decision'=> 'boolean',
            'notify_on_etims_failure'    => 'boolean',
        ]);
 
        $settings = CompanySetting::current();

        // The secret key is write-only: an empty field keeps the saved one.
        if (blank($data['paystack_secret_key'] ?? null)) {
            unset($data['paystack_secret_key']);
        }

        $wasAutoTheme = (bool) $settings->theme_from_logo;
        $wantsAutoTheme = array_key_exists('theme_from_logo', $data)
            ? (bool) $data['theme_from_logo']
            : $wasAutoTheme;

        if ($wantsAutoTheme && ! $wasAutoTheme && $settings->company_logo_path && Storage::disk('public')->exists($settings->company_logo_path)) {
            $palette = app(LogoColorExtractor::class)->extract(Storage::disk('public')->path($settings->company_logo_path));
            if ($palette) {
                $data['brand_primary'] = $palette['primary'];
                $data['brand_secondary'] = $palette['secondary'];
                $data['brand_accent'] = $palette['accent'];
            }
        }

        $settings->update($data);

        return back()->with('success', 'Company settings saved.');
    }

    public function uploadLogo(Request $request)
    {
        $request->validate([
            'logo' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048',
            'theme_from_logo' => 'nullable|boolean',
        ]);

        $settings = CompanySetting::current();

        if ($settings->company_logo_path) {
            Storage::disk('public')->delete($settings->company_logo_path);
        }

        $path = $request->file('logo')->store('logos', 'public');
        $absolute = Storage::disk('public')->path($path);

        $extractTheme = $request->has('theme_from_logo')
            ? $request->boolean('theme_from_logo')
            : $settings->theme_from_logo !== false;

        $updates = [
            'company_logo_path' => $path,
            'theme_from_logo' => $extractTheme,
        ];

        $themeUpdated = false;
        if ($extractTheme) {
            $palette = app(LogoColorExtractor::class)->extract($absolute);
            if ($palette) {
                $updates['brand_primary'] = $palette['primary'];
                $updates['brand_secondary'] = $palette['secondary'];
                $updates['brand_accent'] = $palette['accent'];
                $themeUpdated = true;
            }
        }

        $settings->update($updates);

        $message = $themeUpdated
            ? 'Logo updated and theme colours were matched to your logo.'
            : 'Logo updated.';

        return back()->with('success', $message);
    }

    public function deleteLogo()
    {
        $settings = CompanySetting::current();

        if ($settings->company_logo_path) {
            Storage::disk('public')->delete($settings->company_logo_path);
        }

        $updates = ['company_logo_path' => null];

        if ($settings->theme_from_logo !== false) {
            $updates['brand_primary'] = null;
            $updates['brand_secondary'] = null;
            $updates['brand_accent'] = null;
        }

        $settings->update($updates);

        return back()->with('success', 'Company logo removed.');
    }

    /** Choose the public homepage layout and its optional headline/intro text. */
    public function updateHomepage(Request $request)
    {
        $data = $request->validate([
            'homepage_template'    => ['required', Rule::in(CompanySetting::HOMEPAGE_TEMPLATES)],
            'homepage_match_theme' => ['required', 'boolean'],
            'homepage_headline'    => ['nullable', 'string', 'max:120'],
            'homepage_intro'       => ['nullable', 'string', 'max:500'],
        ]);

        CompanySetting::current()->update($data);

        return back()->with('success', 'Homepage saved.');
    }

    public function logo()
    {
        $settings = CompanySetting::current();

        if (! $settings->company_logo_path || ! Storage::disk('public')->exists($settings->company_logo_path)) {
            abort(404);
        }

        return Storage::disk('public')->response($settings->company_logo_path, null, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function testEtims()
    {
        try {
            $result = app(EtimsService::class)->testConnection();
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
