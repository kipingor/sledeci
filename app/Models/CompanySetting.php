<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Singleton-style company settings.
 * Always use CompanySetting::current() — never instantiate directly.
 */
class CompanySetting extends Model
{
    protected $table = 'company_settings';

    protected $fillable = [
        // Identity
        'company_name', 'company_email', 'company_phone',
        'company_address', 'company_city', 'company_country', 'company_logo_path',
        'brand_primary', 'brand_secondary', 'brand_accent', 'theme_from_logo',
        'homepage_template', 'homepage_match_theme', 'homepage_headline', 'homepage_intro',
        'disabled_modules',
        'ai_provider', 'ai_plan', 'ai_subscription_status',
        'ai_stripe_customer_id', 'ai_stripe_subscription_id', 'ai_subscription_ends_at',
        'ai_gemini_key', 'ai_openai_key', 'ai_anthropic_key',

        // Tax / KRA
        'kra_pin', 'kra_branch_name', 'kra_branch_id',
        'vat_number', 'default_vat_rate', 'vat_registered',

        // eTIMS
        'etims_enabled', 'etims_environment', 'etims_device_serial',
        'etims_branch_id', 'etims_taxpayer_pin', 'etims_device_cert',
        'etims_auto_submit', 'etims_invoice_prefix',
        'etims_last_invoice_sequence', 'etims_last_sync_at', 'etims_metadata',

        // Payment details shown on invoices / proposals
        'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no', 'bank_swift',
        'mpesa_paybill', 'mpesa_account', 'mpesa_till',

        // Paystack online payments
        'paystack_enabled', 'paystack_public_key', 'paystack_secret_key',

        // Financial defaults
        'default_currency', 'fiscal_year_start', 'date_format',

        // Maker-checker
        'maker_checker_enabled', 'maker_checker_tenders', 'maker_checker_rfp',
        'maker_checker_invoices', 'maker_checker_purchase_orders',
        'maker_checker_min_approvals', 'maker_checker_approver_roles',

        // Notifications
        'notify_on_approval_request', 'notify_on_approval_decision',
        'notify_on_etims_failure',
    ];

    protected $casts = [
        'vat_registered'               => 'boolean',
        'default_vat_rate'             => 'decimal:2',
        'etims_enabled'                => 'boolean',
        'etims_auto_submit'            => 'boolean',
        'etims_last_invoice_sequence'  => 'integer',
        'etims_last_sync_at'           => 'datetime',
        'etims_metadata'               => 'array',
        'maker_checker_enabled'        => 'boolean',
        'maker_checker_tenders'        => 'boolean',
        'maker_checker_rfp'            => 'boolean',
        'maker_checker_invoices'       => 'boolean',
        'maker_checker_purchase_orders'=> 'boolean',
        'maker_checker_min_approvals'  => 'integer',
        'maker_checker_approver_roles' => 'array',
        'disabled_modules'             => 'array',
        'notify_on_approval_request'   => 'boolean',
        'notify_on_approval_decision'  => 'boolean',
        'notify_on_etims_failure'      => 'boolean',
        'theme_from_logo'              => 'boolean',
        'homepage_match_theme'         => 'boolean',
        'ai_subscription_ends_at'      => 'datetime',
        // BYOK keys encrypted at rest
        'ai_gemini_key'                => 'encrypted',
        'ai_openai_key'                => 'encrypted',
        'ai_anthropic_key'             => 'encrypted',
        'paystack_enabled'             => 'boolean',
        'paystack_secret_key'          => 'encrypted',
    ];

    /** Secrets never go to the browser via toArray()/JSON. */
    protected $hidden = [
        'ai_gemini_key', 'ai_openai_key', 'ai_anthropic_key', 'paystack_secret_key',
    ];

    private const CACHE_KEY = 'company_settings';

    /** Public homepage layouts; keys match resources/js/pages/welcome.tsx. */
    public const HOMEPAGE_TEMPLATES = ['default', 'business', 'spotlight', 'minimal'];

    // ── Singleton accessor ─────────────────────────────────────────────────────

    public static function current(): self
    {
        // Laravel 13 refuses to unserialize arbitrary classes from the cache
        // (cache.serializable_classes), so cache the raw attributes, not the model.
        $attributes = Cache::remember(self::CACHE_KEY, 3600, function () {
            return static::firstOrCreate([], ['company_name' => config('app.name')])->getAttributes();
        });

        return (new self)->newFromBuilder($attributes);
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    protected static function booted(): void
    {
        static::saved(fn() => static::clearCache());
        static::updated(fn() => static::clearCache());
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    public function makerCheckerEnabledFor(string $module): bool
    {
        if (! $this->maker_checker_enabled) {
            return false;
        }

        return (bool) match ($module) {
            'tenders'         => $this->maker_checker_tenders,
            'rfp'             => $this->maker_checker_rfp,
            'invoices'        => $this->maker_checker_invoices,
            'purchase_orders' => $this->maker_checker_purchase_orders,
            default           => false,
        };
    }

    public function nextEtimsSequence(): int
    {
        $this->increment('etims_last_invoice_sequence');
        return $this->etims_last_invoice_sequence;
    }

    /** Paystack is switched on and has a secret key (from settings or PAYSTACK_SECRET_KEY). */
    public function paystackReady(): bool
    {
        return (bool) $this->paystack_enabled && filled($this->paystackSecretKey());
    }

    public function paystackSecretKey(): ?string
    {
        return $this->paystack_secret_key ?: config('services.paystack.secret_key');
    }

    public function logoUrl(): ?string
    {
        if (! $this->company_logo_path) {
            return null;
        }

        return route('brand.logo', ['v' => substr(md5($this->company_logo_path), 0, 8)], false);
    }

    /**
     * Base64 data URI for the company logo so DomPDF renders it reliably
     * without HTTP loopback or filesystem chroot issues.
     */
    public function logoDataUri(): ?string
    {
        $bytes = null;
        $mime = null;

        if ($this->company_logo_path && Storage::disk('public')->exists($this->company_logo_path)) {
            $bytes = Storage::disk('public')->get($this->company_logo_path);
            $mime = Storage::disk('public')->mimeType($this->company_logo_path) ?: null;
        } elseif ($fallback = config('company.logo_path')) {
            if (is_string($fallback) && is_file($fallback)) {
                $bytes = file_get_contents($fallback) ?: null;
                $mime = @mime_content_type($fallback) ?: null;
            }
        }

        if (! $bytes) {
            return null;
        }

        $mime = $mime ?: 'image/png';

        return "data:{$mime};base64,".base64_encode($bytes);
    }

    /** @return array{primary: ?string, secondary: ?string, accent: ?string, logo_url: ?string, theme_from_logo: bool, company_name: ?string, on_website: bool} */
    public function brandPalette(): array
    {
        return [
            'primary' => $this->brand_primary ?: config('company.brand_color'),
            'secondary' => $this->brand_secondary ?: config('company.brand_dark'),
            'accent' => $this->brand_accent,
            'logo_url' => $this->logoUrl(),
            'theme_from_logo' => (bool) $this->theme_from_logo,
            'company_name' => $this->company_name ?: config('company.name'),
            // Whether the public website uses these colours too.
            'on_website' => $this->homepage_match_theme ?? true,
        ];
    }

    /**
     * VAT rate (%) to charge on a new sale: always 0 unless the company is VAT registered.
     */
    public function vatRate(?float $requested = null): float
    {
        return $this->vat_registered ? $requested ?? (float) $this->default_vat_rate : 0.0;
    }

    /** First day of the financial year that contains the date (fiscal_year_start is MM-01). */
    public function fiscalYearStart(\DateTimeInterface $date): Carbon
    {
        $date = Carbon::instance($date)->startOfDay();
        $start = Carbon::create($date->year, (int) substr($this->fiscal_year_start ?: '01-01', 0, 2), 1);

        return $start->gt($date) ? $start->subYear() : $start;
    }

    /**
     * Merged company identity, logo, and theme palette for PDF and email templates.
     *
     * @return array<string, mixed>
     */
    public function documentCompany(): array
    {
        $base = config('company', []);
        $primary = $this->normalizeHex($this->brand_primary) ?? $this->normalizeHex($base['brand_color'] ?? null) ?? '#F59E0B';
        $dark = $this->normalizeHex($this->brand_secondary) ?? $this->normalizeHex($base['brand_dark'] ?? null) ?? '#111827';
        $accent = $this->normalizeHex($this->brand_accent) ?? $primary;

        $darkIsLight = $this->isLightHex($dark);

        return array_merge($base, array_filter([
            'name' => $this->company_name,
            'email' => $this->company_email,
            'phone' => $this->company_phone,
            'address' => $this->company_address,
            'city' => $this->company_city,
            'country' => $this->company_country,
            'kra_pin' => $this->kra_pin,
            'vat_number' => $this->vat_number,
            'bank_name' => $this->bank_name,
            'bank_branch' => $this->bank_branch,
            'bank_account_name' => $this->bank_account_name,
            'bank_account_no' => $this->bank_account_no,
            'bank_swift' => $this->bank_swift,
            'mpesa_paybill' => $this->mpesa_paybill,
            'mpesa_account' => $this->mpesa_account,
            'mpesa_till' => $this->mpesa_till,
        ], fn ($v) => filled($v)), [
            'paystack_enabled' => $this->paystackReady(),
            'vat_registered' => $this->vat_registered ?? ($base['vat_registered'] ?? false),
            'default_vat_rate' => $this->default_vat_rate ?? ($base['default_vat_rate'] ?? 16),
            'brand_color' => $primary,
            'brand_dark' => $dark,
            'brand_accent' => $accent,
            'brand_on_dark' => $darkIsLight ? '#111827' : '#FFFFFF',
            'brand_on_dark_muted' => $darkIsLight ? '#4B5563' : '#9CA3AF',
            'brand_on_primary' => $this->isLightHex($primary) ? '#111827' : '#FFFFFF',
            'brand_soft' => $this->mixWithWhite($primary, 0.90),
            'brand_border' => $this->mixWithWhite($primary, 0.55),
            'brand_soft_text' => $this->darkenHex($primary, 0.45),
            'logo_url' => $this->logoUrl(),
            'logo_data_uri' => $this->logoDataUri(),
        ]);
    }

    private function normalizeHex(?string $hex): ?string
    {
        if (! is_string($hex)) {
            return null;
        }

        $hex = trim($hex);
        if (preg_match('/^#([0-9A-Fa-f]{6})$/', $hex)) {
            return strtoupper($hex);
        }

        if (preg_match('/^#([0-9A-Fa-f]{3})$/', $hex, $m)) {
            $h = $m[1];

            return strtoupper('#'.$h[0].$h[0].$h[1].$h[1].$h[2].$h[2]);
        }

        return null;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function rgbFromHex(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }

    private function isLightHex(string $hex): bool
    {
        [$r, $g, $b] = $this->rgbFromHex($hex);

        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255 > 0.62;
    }

    private function mixWithWhite(string $hex, float $whiteRatio): string
    {
        [$r, $g, $b] = $this->rgbFromHex($hex);

        return sprintf(
            '#%02X%02X%02X',
            min(255, (int) round($r + (255 - $r) * $whiteRatio)),
            min(255, (int) round($g + (255 - $g) * $whiteRatio)),
            min(255, (int) round($b + (255 - $b) * $whiteRatio)),
        );
    }

    private function darkenHex(string $hex, float $amount): string
    {
        [$r, $g, $b] = $this->rgbFromHex($hex);

        return sprintf(
            '#%02X%02X%02X',
            max(0, (int) round($r * (1 - $amount))),
            max(0, (int) round($g * (1 - $amount))),
            max(0, (int) round($b * (1 - $amount))),
        );
    }

    public function hasActiveAiSubscription(): bool
    {
        if (($this->ai_plan ?? 'free') === 'free') {
            return false;
        }
        if ($this->ai_subscription_status === 'active') {
            return true;
        }
        if ($this->ai_subscription_ends_at && $this->ai_subscription_ends_at->isFuture()) {
            return true;
        }

        return false;
    }
}
