<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use App\Services\AI\AiProviderResolver;
use App\Services\AI\NullOpenAIClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    private const STEPS = ['business', 'clients', 'offer', 'voice', 'tenders'];

    /** Fields typed as one item per line in the form, stored as JSON arrays. */
    private const LIST_FIELDS = [
        'services', 'target_industries', 'target_regions', 'do_not_contact',
        'competitors', 'tender_sources', 'certifications',
    ];

    public function __construct(private AiProviderResolver $resolver) {}

    public function show(Request $request): Response
    {
        $this->authorizeAdmin($request);

        $profile = BusinessProfile::current();

        return Inertia::render('onboarding/index', [
            'profile'   => $this->present($profile),
            'completed' => $profile->isOnboarded(),
            'ai_available' => ! ($this->resolver->resolve() instanceof NullOpenAIClient),
        ]);
    }

    /**
     * One turn of the AI interview. The browser keeps the transcript; the
     * model answers with a reply plus any profile fields it learned, which go
     * through the same validation as the form before they are saved.
     */
    public function chat(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'messages'           => ['present', 'array', 'max:60'],
            'messages.*.role'    => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:4000'],
        ]);

        $client = $this->resolver->resolve();
        if ($client instanceof NullOpenAIClient) {
            return response()->json(['message' => 'AI is not set up yet.'], 409);
        }

        $profile = BusinessProfile::current();

        try {
            $raw = $client->chat(
                array_merge([['role' => 'system', 'content' => $this->interviewPrompt($profile)]], $data['messages']),
                ['temperature' => 0.4, 'max_tokens' => 4096],
            );
        } catch (\Throwable $e) {
            Log::warning('Onboarding interview AI call failed', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'The AI did not answer. Try again, or switch to the form.'], 502);
        }

        [$reply, $updates] = $this->parseTurn($raw);

        if ($updates !== []) {
            $profile->update($this->normalize($this->validUpdates($updates)));
        }

        return response()->json([
            'reply'   => $reply,
            'profile' => $this->present($profile->fresh()),
            'missing' => $profile->fresh()->missingForOnboarding(),
        ]);
    }

    /** Save a free Gemini key from the onboarding screen, after checking it works. */
    public function saveAiKey(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $key = trim($request->validate(['gemini_key' => ['required', 'string', 'max:500']])['gemini_key']);

        // Listing models costs no quota and fails on a bad key.
        $ok = rescue(fn () => Http::timeout(15)
            ->withHeaders(['x-goog-api-key' => $key])
            ->get('https://generativelanguage.googleapis.com/v1beta/models')
            ->successful(), false, false);

        if (! $ok) {
            return back()->withErrors(['gemini_key' => 'Google did not accept that key. Check it was copied in full and try again.']);
        }

        CompanySetting::current()->update(['ai_gemini_key' => $key]);

        return back()->with('success', 'AI is set up. You can start the interview.');
    }

    public function update(Request $request, string $step): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(in_array($step, self::STEPS, true), 404);

        $data = $request->validate($this->rules($step, $request));

        BusinessProfile::current()->update($this->normalize($data));

        return back();
    }

    public function complete(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $profile = BusinessProfile::current();
        $missing = $profile->missingForOnboarding();

        if ($missing !== []) {
            $names = array_map(fn ($f) => Str::of($f)->replace('_', ' ')->lower()->toString(), $missing);

            return back()->withErrors(['complete' => 'Fill in these before finishing: '.implode(', ', $names).'.']);
        }

        $profile->forceFill([
            'onboarding_completed_at' => now(),
            'completed_by'            => $request->user()->id,
        ])->save();

        return redirect()->route('web.dashboard')->with('success', 'Your business profile is saved. Agents can now use it.');
    }

    private function interviewPrompt(BusinessProfile $profile): string
    {
        $fields = collect(self::STEPS)
            ->flatMap(fn ($step) => array_keys($this->rules($step, new Request)))
            ->implode(', ');

        $current = json_encode($this->present($profile), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $missing = implode(', ', $profile->missingForOnboarding()) ?: 'none';

        return <<<PROMPT
        You are Sledeci's onboarding assistant. Interview the owner of a small business so that
        Sledeci's sales agents can describe the business, find ideal clients, write emails in its
        voice, and optionally pursue tenders. The chat opened with you asking what the business is
        called and what it does. Be warm, brief and plain-spoken. Ask one or two
        questions at a time, starting with whatever required field is still missing. Offer an
        example answer when a question is abstract. When nothing required is missing, say so and
        tell them to press "Finish setup", and offer to cover the optional fields.

        Profile fields: {$fields}.
        List fields (services, target_industries, target_regions, do_not_contact, competitors,
        tender_sources, certifications) are arrays of short strings. pricing_currency is a 3-letter
        code such as KES. Money fields are plain numbers. tenders_enabled is true or false.
        email_signature is the sign-off block for outgoing emails (name, title, company, phone).

        Current profile: {$current}
        Required fields still missing: {$missing}

        Answer ONLY with a JSON object, no code fences:
        {"reply": "<your message to the owner>", "updates": {"<field>": <value>, ...}}
        Put in "updates" only what the owner has told you or clearly confirmed, using the owner's
        meaning; leave it empty otherwise.
        PROMPT;
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function parseTurn(string $raw): array
    {
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        $json = ($start !== false && $end !== false) ? json_decode(substr($raw, $start, $end - $start + 1), true) : null;

        if (! is_array($json) || ! is_string($json['reply'] ?? null)) {
            return [trim($raw), []];
        }

        return [trim($json['reply']), is_array($json['updates'] ?? null) ? $json['updates'] : []];
    }

    /** Keep only the fields that pass the form's own rules (required relaxed, since turns are partial). */
    private function validUpdates(array $updates): array
    {
        $updates = array_map(fn ($v) => is_array($v) ? implode("\n", array_filter($v, 'is_scalar')) : $v, $updates);
        $request = new Request($updates);

        $rules = collect(self::STEPS)
            ->flatMap(fn ($step) => $this->rules($step, $request))
            ->only(array_keys($updates))
            ->map(fn ($r) => array_map(fn ($rule) => $rule === 'required' ? 'sometimes' : $rule, $r))
            ->all();

        // valid() also returns keys that have no rule, so limit to known fields.
        return array_intersect_key(Validator::make($updates, $rules)->valid(), $rules);
    }

    private function authorizeAdmin(Request $request): void
    {
        // Role check rather than a permission: a brand-new super admin has no
        // permissions until the role seeder has run.
        abort_unless($request->user()?->hasAnyRole(['super-admin', 'admin']), 403);
    }

    private function rules(string $step, Request $request): array
    {
        $text = fn (bool $required = false, int $max = 3000) => [$required ? 'required' : 'nullable', 'string', 'max:'.$max];

        return match ($step) {
            'business' => [
                'business_name'   => $text(true, 255),
                'description'     => $text(true),
                'services'        => $text(true),
                'differentiators' => $text(),
            ],
            'clients' => [
                'ideal_client'      => $text(true),
                'target_industries' => $text(),
                'target_regions'    => $text(true),
                'buying_signals'    => $text(),
            ],
            'offer' => [
                'pricing_currency'     => ['required', 'string', 'size:3'],
                'pricing_min'          => ['nullable', 'numeric', 'min:0'],
                'pricing_max'          => array_merge(
                    ['nullable', 'numeric', 'min:0'],
                    $request->filled('pricing_min') ? ['gte:pricing_min'] : []
                ),
                'typical_project_size' => $text(),
            ],
            'voice' => [
                'tone_of_voice'   => $text(true),
                'email_signature' => $text(true, 1000),
                'sending_domain'  => ['nullable', 'string', 'max:255'],
                'do_not_contact'  => $text(),
                'competitors'     => $text(),
            ],
            'tenders' => [
                'tenders_enabled'  => ['required', 'boolean'],
                'tender_sources'   => $text(),
                'certifications'   => $text(),
                'tender_min_value' => ['nullable', 'numeric', 'min:0'],
                'tender_max_value' => array_merge(
                    ['nullable', 'numeric', 'min:0'],
                    $request->filled('tender_min_value') ? ['gte:tender_min_value'] : []
                ),
                'bid_notes'        => $text(),
            ],
        };
    }

    /** Turn one-per-line text into arrays and uppercase the currency. */
    private function normalize(array $data): array
    {
        foreach (self::LIST_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = collect(preg_split('/\R/', (string) $data[$field]))
                    ->map(fn ($line) => trim($line))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        if (isset($data['pricing_currency'])) {
            $data['pricing_currency'] = Str::upper($data['pricing_currency']);
        }

        return $data;
    }

    /** Profile as plain strings for the form (lists become one item per line). */
    private function present(BusinessProfile $profile): array
    {
        $out = [];

        foreach ($profile->getAttributes() as $key => $_) {
            $value = $profile->{$key};

            $out[$key] = match (true) {
                in_array($key, self::LIST_FIELDS, true) => implode("\n", $value ?? []),
                $key === 'tenders_enabled'              => (bool) $value,
                default                                  => $value === null ? '' : (string) $value,
            };
        }

        return $out;
    }
}
