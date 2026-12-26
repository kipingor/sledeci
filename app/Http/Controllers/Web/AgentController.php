<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Services\ActivityService;
use App\Services\AgentRoster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** All agents in one place. Administrators only, through the "agents" module. */
class AgentController extends Controller
{
    public function index(Request $request, AgentRoster $roster): Response
    {
        return Inertia::render('agents', ['agents' => $roster->forAdmin($request->user())]);
    }

    public function update(Request $request, string $agent): RedirectResponse
    {
        abort_unless(array_key_exists($agent, AgentRoster::SWITCHES), 404);
        $on = $request->validate(['on' => 'required|boolean'])['on'];
        $profile = BusinessProfile::current();
        $column = AgentRoster::SWITCHES[$agent];

        $others = array_values(array_diff($profile->agents_off ?? [], [$agent]));

        $profile->update($column ? [$column => $on] : ['agents_off' => $on ? $others : [...$others, $agent]]);
        ActivityService::log('agent_switched', $profile, [], ['agent' => $agent, 'on' => (bool) $on]);

        return back()->with('success', $on ? 'Switched on.' : 'Switched off. It stops drafting until you switch it on again.');
    }
}
