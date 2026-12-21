<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Which parts of the app a business uses. Turned-off modules are hidden from the
 * sidebar and search; the pages themselves stay reachable for anyone with access.
 * Keys must match the `area` values in resources/js/lib/navigation.ts.
 */
class ModulesController extends Controller
{
    public const MODULES = ['sales', 'tenders', 'projects', 'field', 'finance', 'sacco', 'stock', 'pos', 'hr', 'payroll'];

    public function update(Request $request): RedirectResponse
    {
        // Role check, same as onboarding: a new super admin has no permissions yet.
        abort_unless($request->user()?->hasAnyRole(['super-admin', 'admin']), 403);

        $data = $request->validate([
            'enabled' => ['present', 'array'],
            'enabled.*' => ['string', Rule::in(self::MODULES)],
        ]);

        CompanySetting::current()->update([
            'disabled_modules' => array_values(array_diff(self::MODULES, $data['enabled'])),
        ]);

        return back()->with('success', 'Modules updated.');
    }
}
