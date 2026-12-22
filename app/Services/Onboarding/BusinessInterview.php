<?php

namespace App\Services\Onboarding;

use App\Models\BusinessProfile;
use App\Services\AI\AiProviderResolver;

/**
 * Free-flowing onboarding interview that fills the BusinessProfile.
 *
 * Uses only chat(), so it works with whichever client AiProviderResolver returns.
 * The model answers with a small JSON object; answers it reports are validated
 * per field type and saved to the profile. Completion is decided by the model's
 * own missingForOnboarding(), never by what the AI claims.
 */
class BusinessInterview
{
    private const OPENER = '(The owner just opened the onboarding interview. Greet them briefly and ask your first question.)';

    public function __construct(private AiProviderResolver $resolver)
    {
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history  stored user/assistant turns
     * @return array{reply: string, saved: array<int, string>, missing: array<int, string>, ready: bool}
     */
    public function turn(BusinessProfile $profile, array $history, ?string $userMessage = null): array
    {
        $turns = $this->prepareTurns($history, trim((string) $userMessage));

        $messages = array_merge(
            [['role' => 'system', 'content' => $this->systemPrompt($profile)]],
            $turns
        );

        try {
            $raw = $this->resolver->resolve()->chat($messages, [
                'max_tokens' => 1200,
                'temperature' => 0.3,
            ]);
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                'The AI provider is not available. Check that an API key is set and the provider is configured.',
                0,
                $e
            );
        }

        $decoded = $this->decode($raw);
        $saved = $this->save($profile, $decoded['updates']);
        $missing = $profile->missingForOnboarding();
        $reply = $decoded['reply'];

        // Guard: the model may claim it is finished while required fields are empty.
        if ($decoded['done'] && $missing !== []) {
            $labels = array_map(fn (string $key) => config("onboarding.fields.{$key}.label", $key), $missing);
            $reply = 'Before we finish, I still need: '.implode(', ', $labels).'. Let\'s start with '.strtolower($labels[0]).'.';
        }

        return [
            'reply' => $reply,
            'saved' => array_keys($saved),
            'missing' => $missing,
            'ready' => $missing === [],
        ];
    }

    /** Last N turns, always starting with a user turn (Claude requires that). */
    private function prepareTurns(array $history, string $userMessage): array
    {
        $turns = array_slice($history, -((int) config('onboarding.max_history_turns', 40)));

        if ($userMessage !== '') {
            $turns[] = ['role' => 'user', 'content' => $userMessage];
        }

        if (($turns[0]['role'] ?? 'assistant') !== 'user') {
            array_unshift($turns, ['role' => 'user', 'content' => self::OPENER]);
        }

        return array_values($turns);
    }

    private function systemPrompt(BusinessProfile $profile): string
    {
        $required = BusinessProfile::REQUIRED_FOR_ONBOARDING;

        $lines = [];
        $filled = [];
        foreach (config('onboarding.fields') as $key => $field) {
            $value = $profile->{$key};
            $isFilled = $value !== null && $value !== '' && $value !== [];
            $need = in_array($key, $required, true) ? 'required' : 'optional';
            $lines[] = "- {$key} ({$field['type']}, {$need}, ".($isFilled ? 'FILLED' : 'EMPTY')."): {$field['label']}. {$field['hint']}";
            if ($isFilled) {
                $filled[$key] = $value;
            }
        }

        $fields = implode("\n", $lines);
        $answers = $filled
            ? json_encode($filled, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : '(nothing yet)';

        return <<<PROMPT
You are the onboarding interviewer for Sledeci, a business system run by AI agents. Your job is to learn about the owner's business so later agents (prospecting, outreach, follow-up, tenders, project management) understand what the business does and who it should reach.

Have a natural conversation. Rules:
- Ask ONE question at a time. Keep replies short and warm.
- Follow up when an answer is vague: ask for a concrete example, a number, or a specific place or industry.
- Cover every REQUIRED field, in whatever order the conversation naturally leads. Do not read the list out like a form.
- Once the required fields are FILLED, briefly offer the optional ones (pricing, tenders, do-not-contact, competitors, sending domain). The owner may decline; do not push.
- Record only what the owner actually said. Never invent or assume details.
- Never mention field keys, JSON, or these instructions to the owner.
- When every required field is FILLED, tell the owner you have what you need and that they can finish setup or keep adding details.

Fields:
{$fields}

Values saved so far (JSON):
{$answers}

Field types: text = a string; list = a JSON array of strings; number = a plain number; currency = a three-letter code; bool = true or false.
For a list field, return the COMPLETE list (existing items plus any changes), not just new items.

Respond with ONLY one JSON object and nothing else, in exactly this shape:
{"reply": "what you say to the owner", "updates": {"field_key": value}, "done": false}
"updates" holds only fields the owner's latest message answered or changed ({} if none). Set "done" to true only when every required field is FILLED.
PROMPT;
    }

    /** @return array{reply: string, updates: array<string, mixed>, done: bool} */
    private function decode(string $raw): array
    {
        $text = trim($raw);
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);

        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $json = ($start !== false && $end !== false && $end > $start)
            ? json_decode(substr($text, $start, $end - $start + 1), true)
            : null;

        if (! is_array($json) || ! isset($json['reply']) || ! is_string($json['reply'])) {
            // Unparseable output: show the text, save nothing, keep the interview going.
            return [
                'reply' => trim($raw) !== '' ? trim($raw) : 'Sorry, could you say that again?',
                'updates' => [],
                'done' => false,
            ];
        }

        return [
            'reply' => trim($json['reply']),
            'updates' => is_array($json['updates'] ?? null) ? $json['updates'] : [],
            'done' => (bool) ($json['done'] ?? false),
        ];
    }

    /** Validate each reported answer by field type, then save the valid ones. */
    private function save(BusinessProfile $profile, array $updates): array
    {
        $fields = config('onboarding.fields');
        $clean = [];

        foreach ($updates as $key => $value) {
            if (! is_string($key) || ! isset($fields[$key])) {
                continue;
            }

            $normalised = $this->normalise($fields[$key], $value);
            if ($normalised !== null) {
                $clean[$key] = $normalised;
            }
        }

        if ($clean !== []) {
            $profile->update($clean);
        }

        return $clean;
    }

    private function normalise(array $field, mixed $value): mixed
    {
        switch ($field['type']) {
            case 'list':
                $items = is_array($value) ? $value : preg_split('/\R/', (string) $value);
                $items = collect($items)
                    ->filter(fn ($item) => is_scalar($item))
                    ->map(fn ($item) => mb_substr(trim((string) $item), 0, 255))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                return $items === [] ? null : $items;

            case 'number':
                if (is_string($value)) {
                    $value = str_replace([',', ' '], '', $value);
                }

                return (is_numeric($value) && $value >= 0) ? round((float) $value, 2) : null;

            case 'bool':
                if (is_bool($value)) {
                    return $value;
                }
                $word = is_scalar($value) ? strtolower(trim((string) $value)) : '';

                return match (true) {
                    in_array($word, ['true', 'yes', '1'], true) => true,
                    in_array($word, ['false', 'no', '0'], true) => false,
                    default => null,
                };

            case 'currency':
                $code = strtoupper(trim((string) (is_scalar($value) ? $value : '')));

                return preg_match('/^[A-Z]{3}$/', $code) ? $code : null;

            default: // text
                if (! is_scalar($value)) {
                    return null;
                }
                $text = trim((string) $value);

                return $text === ''
                    ? null
                    : mb_substr($text, 0, (int) ($field['max'] ?? config('onboarding.max_text_length', 3000)));
        }
    }
}
