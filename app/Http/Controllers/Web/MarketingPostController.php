<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\MarketingPost;
use App\Services\ActivityService;
use App\Services\PostWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Drafted social media posts. Administrators only, through the "marketing" module. */
class MarketingPostController extends Controller
{
    private const REASONS = [
        'not_ready' => 'Your business profile needs a description, services, ideal client and tone of voice first.',
        'no_ai' => 'No AI key is set up. Add one under Settings > AI.',
        'enough_waiting' => 'There are already '.PostWriter::MAX_WAITING.' posts waiting. Use or skip one first.',
        'failed' => 'The AI did not write a usable post. Try again in a minute.',
        'busy' => 'A post is already being written.',
    ];

    public function index(PostWriter $writer): Response
    {
        return Inertia::render('marketing', [
            'on' => (bool) BusinessProfile::current()->marketing_enabled,
            'problem' => self::REASONS[$writer->problem()] ?? null,
            'drafts' => MarketingPost::where('status', 'draft')->latest('id')->get(['id', 'body', 'created_at']),
            'posted' => MarketingPost::where('status', 'posted')->latest('updated_at')->limit(10)->get(['id', 'body', 'updated_at']),
        ]);
    }

    public function store(PostWriter $writer): RedirectResponse
    {
        $result = $writer->draft();

        return $result === 'drafted' ? back()->with('success', 'A new post is ready to check.') : back()->with('error', self::REASONS[$result]);
    }

    public function update(Request $request, MarketingPost $post): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|in:posted,skipped', 'body' => 'required_if:status,posted|string|max:3000']);
        if ($post->status !== 'draft') {
            return back()->with('error', 'This post was already dealt with.');
        }
        $post->update($data);
        ActivityService::log("post_{$data['status']}", $post);

        return back()->with('success', $data['status'] === 'posted' ? 'Marked as posted.' : 'Skipped.');
    }
}
