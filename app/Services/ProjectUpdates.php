<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BusinessProfile;
use App\Models\MessageLog;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Drafts a weekly update for the client of each running project, from the tasks and milestones recorded.
 * Worked out live. It never sends anything itself; the project's owner or an admin presses Send on each one.
 */
class ProjectUpdates
{
    private const EVERY_DAYS = 7;

    /** After a long silence, only the last month is news. */
    private const LOOK_BACK_DAYS = 31;

    private const MAX_ITEMS = 6;

    public function __construct(private MessagingService $messaging) {}

    /** @return Collection<int, array> projects this user may write about, longest without an update first */
    public function waiting(User $user): Collection
    {
        if (! BusinessProfile::current()->agentOn('project_updates')) {
            return collect();
        }

        $projects = Project::with(['client', 'tasks', 'milestones'])->where('status', 'active')->whereNotNull('client_id')->get()
            ->filter(fn (Project $project) => $user->can('update', $project));
        $sent = MessageLog::whereIn('id', MessageLog::where('messageable_type', Project::class)->whereIn('messageable_id', $projects->modelKeys())
            ->where('template', 'project_update')->whereNot('status', 'failed')->groupBy('messageable_id')->selectRaw('MAX(id)'))
            ->get()->keyBy('messageable_id');
        $skipped = AuditLog::where('auditable_type', Project::class)->whereIn('auditable_id', $projects->modelKeys())
            ->where('event', 'project_update_skipped')->groupBy('auditable_id')
            ->selectRaw('auditable_id, MAX(created_at) as at')->pluck('at', 'auditable_id');

        return $projects
            ->filter(fn (Project $project) => Carbon::parse(max(
                (string) ($sent[$project->id] ?? null)?->created_at,
                (string) ($skipped[$project->id] ?? ''),
                (string) $project->created_at,
            ))->startOfDay()->lte(today()->subDays(self::EVERY_DAYS)))
            ->sortBy(fn (Project $project) => (string) ($sent[$project->id] ?? null)?->created_at)
            ->map(fn (Project $project) => $this->draft($project, $sent[$project->id] ?? null))
            ->values();
    }

    public function isWaiting(User $user, Project $project): bool
    {
        return $this->waiting($user)->contains('id', $project->id);
    }

    private function draft(Project $project, ?MessageLog $last): array
    {
        $since = ($last ?? $project)->created_at->startOfDay()->max(today()->subDays(self::LOOK_BACK_DAYS));
        $ends = fn ($task) => $task->endAt ?? $task->due_date;

        // Work finished later on the day of the last update still counts, unless that update already said so.
        $done = $project->milestones->concat($project->tasks)
            ->filter(fn ($item) => $item->completed_at && $item->completed_at->gte($since) && ! str_contains((string) $last?->body, $this->title($item)))
            ->map($this->title(...))->unique();
        $doing = $project->tasks->whereIn('status', ['in_progress', 'review'])->map($this->title(...));
        $next = $project->tasks->where('status', 'todo')
            ->filter(fn ($task) => $ends($task) && $ends($task)->lte(today()->addDays(14)))->sortBy($ends)->map($this->title(...));
        $late = $project->tasks->where('status', '!=', 'done')->filter(fn ($task) => $ends($task)?->lt(today()))->count();

        return [
            'id' => $project->id,
            'name' => $project->name,
            'client' => $project->client->name,
            'client_id' => $project->client->is_client ? $project->client_id : null,
            'since' => $since->toDateString(),
            'last_sent' => $last?->created_at->toDateString(),
            'text' => $this->text($project->name, $done, $doing, $next),
            // For the sender only. Whether to tell the client is their call.
            'late_tasks' => $late,
            'ends_on' => $project->end_date?->toDateString(),
            'past_end' => (bool) $project->end_date?->lt(today()),
            'route' => $this->messaging->routeTo($project->client),
        ];
    }

    /** Short enough that a full draft always fits the 1500 characters a message may have. */
    private function title(Task|Milestone $item): string
    {
        return Str::limit($item->title, 60);
    }

    /** Only what was recorded. Empty when nothing was: a made-up "all is well" would be worse than no update. */
    private function text(string $project, Collection $done, Collection $doing, Collection $next): string
    {
        $parts = collect(['Finished' => $done, 'In progress' => $doing, 'Next' => $next])->filter->isNotEmpty()
            ->map(fn (Collection $items, string $heading) => "{$heading}:\n".$items->take(self::MAX_ITEMS)->map(fn (string $title) => "- {$title}")->implode("\n")
                .($items->count() > self::MAX_ITEMS ? "\n- and ".($items->count() - self::MAX_ITEMS).' more' : ''));

        return $parts->isEmpty() ? '' : "Here is this week's update on {$project}.\n\n".$parts->implode("\n\n")
            ."\n\nIf you have any questions, just reply to this message.";
    }
}
