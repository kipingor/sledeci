<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Services\ActivityService;
use App\Services\Dashboard\MorningBriefService;
use Illuminate\Http\Request;

/** Switches the 07:00 email on or off. The brief on the dashboard stays either way. */
class MorningBriefController extends Controller
{
    public function __invoke(Request $request)
    {
        // The dashboard is open to every signed-in user, so this needs its own check.
        abort_unless(MorningBriefService::visibleTo($request->user()), 403);
        $data = $request->validate(['enabled' => 'required|boolean']);

        $profile = BusinessProfile::current();
        $profile->update(['morning_brief_enabled' => $data['enabled']]);
        ActivityService::log('morning_brief_switched', $profile, [], $data);

        return back()->with('success', $data['enabled'] ? 'The morning brief will be emailed at 07:00.' : 'The morning email is off.');
    }
}
