<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRegistrationEnabled;
use App\Http\Requests\Careers\StoreContactMessageRequest;
use App\Models\CompanySetting;
use App\Models\ContactMessage;
use App\Models\JobPosting;
use App\Support\PublicSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;
use Throwable;

/**
 * Public marketing pages. None of these require a login.
 */
class SiteController extends Controller
{
    public function home(Request $request): Response|RedirectResponse
    {
        $template = PublicSite::template();

        // Admins can preview any template from Settings > Company; everyone else signed in goes to the app.
        $preview = $request->query('preview');
        if (Auth::check()) {
            if (! in_array($preview, CompanySetting::HOMEPAGE_TEMPLATES, true) || ! $request->user()->hasAnyRole(['super-admin', 'admin'])) {
                return redirect()->route('web.dashboard');
            }
            $template = $preview;
        }

        return Inertia::render('welcome', [
            'canRegister' => Features::enabled(Features::registration()) && EnsureRegistrationEnabled::registrationOpen(),
            'openRoles' => JobPosting::open()->count(),
            'template' => $template,
            'company' => PublicSite::company($template),
        ]);
    }

    public function about(): Response
    {
        return Inertia::render('site/about', ['company' => PublicSite::company()]);
    }

    public function solutions(): Response
    {
        return Inertia::render('site/solutions', ['company' => PublicSite::company()]);
    }

    public function terms(): Response
    {
        return Inertia::render('site/terms', [
            'legalName' => config('site.legal_name'),
            'country' => config('site.country'),
            'governingLaw' => config('site.governing_law'),
            'updatedAt' => config('site.terms_updated'),
        ]);
    }

    public function contact(): Response
    {
        $company = PublicSite::company();

        return Inertia::render('site/contact', [
            'company' => $company,
            'details' => [
                'email' => $company['email'] ?? config('site.contact_email'),
                'phone' => $company['phone'] ?? config('site.phone'),
                'address' => $company['address'] ?? config('site.address'),
                'linkedin' => config('site.linkedin_company_url'),
            ],
        ]);
    }

    public function storeContact(StoreContactMessageRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('website');

        $message = ContactMessage::create([...$data, 'ip_address' => $request->ip()]);

        try {
            Mail::raw(
                "New website enquiry #{$message->id}\n\n"
                ."Name: {$message->name}\nEmail: {$message->email}\n"
                .'Phone: '.($message->phone ?: '-')."\nCompany: ".($message->company ?: '-')."\n"
                .'Subject: '.($message->subject ?: '-')."\n\n{$message->message}\n",
                fn ($mail) => $mail
                    ->to(PublicSite::company()['email'] ?? config('site.contact_email'))
                    ->replyTo($message->email, $message->name)
                    ->subject('Website enquiry: '.($message->subject ?: $message->name))
            );
        } catch (Throwable $e) {
            // The enquiry is already saved; a mail outage must not lose it or show an error.
            report($e);
        }

        return back()->with('success', 'Thank you. Your message has been received and we will get back to you shortly.');
    }
}
