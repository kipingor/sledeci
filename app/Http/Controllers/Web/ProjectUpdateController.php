<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\Project;
use App\Services\ActivityService;
use App\Services\MessagingService;
use App\Services\ProjectUpdates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** Weekly updates to clients. People see and send them only for projects they may change. */
class ProjectUpdateController extends Controller
{
    public function __construct(private ProjectUpdates $updates) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Project::class);

        return Inertia::render('projects/updates', [
            'off' => ! BusinessProfile::current()->agentOn('project_updates'),
            'updates' => $this->updates->waiting($request->user()),
        ]);
    }

    public function send(Request $request, Project $project, MessagingService $messaging): RedirectResponse
    {
        $this->authorize('update', $project);
        $data = $request->validate(['text' => 'required|string|max:1500']);

        // One at a time per project, so a double click cannot send the client two updates.
        $lock = Cache::lock("project-update:{$project->id}", 60);
        if (! $lock->get()) {
            return back()->with('error', "An update on {$project->name} is already being sent.");
        }

        try {
            if (! $this->updates->isWaiting($request->user(), $project)) {
                return back()->with('error', "{$project->name} does not need an update now. It was sent, skipped or the project changed in the meantime.");
            }
            $log = $messaging->sendToClient($project->client, "Update on {$project->name}", $data['text'], 'project_update', $project);
        } finally {
            $lock->release();
        }

        if ($log->status !== 'sent') {
            return back()->with('error', $log->exists
                ? "The update on {$project->name} could not be sent. Check your WhatsApp or SMS settings."
                : "{$project->client->name} has no phone number or email to send to. Add one first.");
        }
        ActivityService::log('project_update_sent', $project, [], ['channel' => $log->channel, 'message_log_id' => $log->id]);

        return back()->with('success', "Update on {$project->name} sent to {$project->client->name}.");
    }

    public function skip(Project $project): RedirectResponse
    {
        $this->authorize('update', $project);
        ActivityService::log('project_update_skipped', $project);

        return back()->with('success', "Skipped this week's update on {$project->name}.");
    }
}
