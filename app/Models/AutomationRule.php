<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Mail\WorkflowEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AutomationRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'created_by',
        'name',
        'description',
        'trigger_type',
        'trigger_conditions',
        'action_type',
        'action_config',
        'is_active',
        'execution_count',
        'last_executed_at',
    ];

    protected $casts = [
        'trigger_conditions' => 'array',
        'action_config' => 'array',
        'is_active' => 'boolean',
        'last_executed_at' => 'datetime',
    ];

    /**
     * Get the user who created this rule.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the automation logs for this rule.
     */
    public function logs(): HasMany
    {
        return $this->hasMany(AutomationLog::class);
    }

    /**
     * Scope to get active rules.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to get rules by trigger type.
     */
    public function scopeByTrigger($query, string $triggerType)
    {
        return $query->where('trigger_type', $triggerType);
    }

    /**
     * Check if rule conditions match the trigger data.
     */
    public function matchesConditions(array $data): bool
    {
        if (empty($this->trigger_conditions)) {
            return true;
        }

        foreach ($this->trigger_conditions as $key => $value) {
            if (!isset($data[$key]) || $data[$key] !== $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * Execute the automation action.
     */
    public function execute($triggerable): AutomationLog
    {
        $log = $this->logs()->create([
            'triggerable_type' => get_class($triggerable),
            'triggerable_id' => $triggerable->id,
            'status' => 'processing',
            'payload' => $this->action_config,
            'executed_at' => now(),
        ]);

        try {
            $result = $this->executeAction($triggerable);

            $log->update([
                'status' => 'success',
                'result' => $result,
            ]);

            $this->increment('execution_count');
            $this->update(['last_executed_at' => now()]);

            return $log;
        } catch (\Exception $e) {
            $log->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Execute the specific action.
     */
    protected function executeAction($triggerable): array
    {
        return match ($this->action_type) {
            'create_project' => $this->createProjectAction($triggerable),
            'send_email' => $this->sendEmailAction($triggerable),
            'create_task' => $this->createTaskAction($triggerable),
            default => throw new \Exception("Unknown action type: {$this->action_type}"),
        };
    }

    /**
     * Create project action.
     */
    protected function createProjectAction($triggerable): array
    {
        $config = $this->action_config;

        // Get template if specified
        $template = null;
        if (isset($config['template_id'])) {
            $template = ProjectTemplate::find($config['template_id']);
        }

        // Prepare project data
        $projectName = $this->replaceVariables(
            $config['name_template'] ?? '{lead.title} - Project',
            $triggerable
        );

        $projectDescription = $this->replaceVariables(
            $config['description_template'] ?? 'Project for {lead.title}',
            $triggerable
        );

        $ownerId = $config['owner_id'] ?? $triggerable->owner_id ?? Auth::id();

        // Create project
        $project = Project::create([
            'name' => $projectName,
            'description' => $projectDescription,
            'owner_id' => $ownerId,
            'created_by' => $ownerId,
            'status' => $config['status'] ?? 'active',
            'start_date' => $config['start_date'] ?? now(),
        ]);

        // Create tasks from template
        if ($template) {
            $template->createTasksForProject($project, $triggerable);
        }

        return [
            'project_id' => $project->id,
            'project_name' => $project->name,
            'tasks_created' => $template ? $template->tasks()->count() : 0,
        ];
    }

    /**
     * Send email action.
     *
     * @return array<string, mixed>
     */
    protected function sendEmailAction(Lead|Opportunity $triggerable): array
    {
        $email = $this->emailParams($triggerable);

        Mail::to($email['to'])->send(new WorkflowEmail(
            $email['subject'],
            $email['body'],
            $triggerable instanceof Lead ? $triggerable : $triggerable->lead,
        ));

        return ['email_sent' => true, 'to' => $email['to'], 'subject' => $email['subject']];
    }

    /**
     * Create task action.
     *
     * @return array<string, mixed>
     */
    protected function createTaskAction(Lead|Opportunity $triggerable): array
    {
        $task = Task::create($this->taskAttributes($triggerable));

        return ['task_id' => $task->id, 'task_title' => $task->title, 'project_id' => $task->project_id];
    }

    /**
     * Resolve recipient, subject and body for the send_email action.
     *
     * @return array{to: string, subject: string, body: string}
     */
    protected function emailParams(Lead|Opportunity $triggerable): array
    {
        $config = $this->action_config;

        $to = isset($config['to'])
            ? $this->replaceVariables($config['to'], $triggerable)
            : (($triggerable instanceof Opportunity ? $triggerable->contact_email : null) ?? $triggerable->owner?->email);

        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('send_email: no valid recipient address (got "'.($to ?? '').'")');
        }

        return [
            'to' => $to,
            'subject' => $this->replaceVariables($config['subject'] ?? $this->name, $triggerable),
            'body' => $this->replaceVariables($config['body'] ?? '', $triggerable),
        ];
    }

    /**
     * Resolve the attributes of the task the create_task action makes.
     *
     * @return array<string, mixed>
     */
    protected function taskAttributes(Lead|Opportunity $triggerable): array
    {
        $config = $this->action_config;

        // Tasks always belong to a project, so the rule must name one.
        if (empty($config['project_id']) || ! Project::whereKey($config['project_id'])->exists()) {
            throw new \InvalidArgumentException('create_task: action_config.project_id must name an existing project');
        }

        $priority = $config['priority'] ?? 'medium';
        $priority = $priority === 'critical' ? 'high' : $priority;

        return [
            'project_id' => $config['project_id'],
            'title' => $this->replaceVariables($config['title'] ?? $this->name, $triggerable),
            'description' => isset($config['description'])
                ? $this->replaceVariables($config['description'], $triggerable)
                : null,
            'priority' => in_array($priority, ['low', 'medium', 'high'], true) ? $priority : 'medium',
            'status' => 'todo',
            'assigned_to' => $config['assigned_to'] ?? $triggerable->owner_id,
            'due_date' => isset($config['due_in_days']) ? now()->addDays((int) $config['due_in_days']) : null,
        ];
    }

    /**
     * Describe what the action would do for this triggerable, without doing it.
     *
     * @return array<string, mixed>
     */
    public function preview(Lead|Opportunity $triggerable): array
    {
        $config = $this->action_config;

        return match ($this->action_type) {
            'create_project' => [
                'name' => $this->replaceVariables($config['name_template'] ?? '{lead.title} - Project', $triggerable),
                'description' => $this->replaceVariables($config['description_template'] ?? 'Project for {lead.title}', $triggerable),
                'template_id' => $config['template_id'] ?? null,
            ],
            'send_email' => $this->emailParams($triggerable),
            'create_task' => $this->taskAttributes($triggerable),
            default => throw new \InvalidArgumentException("Unknown action type: {$this->action_type}"),
        };
    }

    /**
     * Replace variables in text with actual values.
     */
    protected function replaceVariables(string $text, $model): string
    {
        // Replace {model.field} with actual values
        return preg_replace_callback('/\{(\w+)\.(\w+)\}/', function ($matches) use ($model) {
            $modelName = $matches[1];
            $field = $matches[2];

            // {lead.x} on a Lead, {opportunity.x} on an Opportunity
            if ($modelName !== Str::snake(class_basename($model))) {
                return $matches[0];
            }

            $value = $model->{$field};

            return (string) ($value instanceof \BackedEnum ? $value->value : ($value ?? $matches[0]));
        }, $text);
    }
}
