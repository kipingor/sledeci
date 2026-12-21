<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9.5pt; color: #1a1a2e; line-height: 1.5; }
.header { background: {{ $brandDark }}; color: {{ $brandOnDark }}; padding: 22px 30px; display: table; width: 100%; }
.header-left  { display: table-cell; vertical-align: middle; width: 60%; }
.header-right { display: table-cell; vertical-align: top; text-align: right; }
.company-name { font-size: 17pt; font-weight: bold; color: {{ $brandColor }}; }
.company-sub  { font-size: 7.5pt; color: {{ $brandOnDarkMuted }}; margin-top: 2px; }
.doc-label    { font-size: 9pt; color: {{ $brandOnDarkMuted }}; text-transform: uppercase; letter-spacing: 0.8px; }
.accent-bar   { background: {{ $brandColor }}; height: 4px; }
.body         { padding: 24px 30px; }
.content h1, .content h2, .content h3 { margin: 14px 0 6px; color: #111827; }
.content p, .content ul, .content ol { margin: 0 0 8px; }
.content ul, .content ol { padding-left: 18px; }
.content table { width: 100%; border-collapse: collapse; margin: 8px 0; }
.content th, .content td { border: 1px solid #e5e7eb; padding: 4px 6px; text-align: left; }
.pay-box { background: {{ $brandSoft }}; border: 1px solid {{ $brandBorder }}; border-radius: 5px; padding: 10px 14px; margin-top: 18px; font-size: 8.5pt; color: {{ $brandSoftText }}; }
.pay-box-title { font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px; }
</style>
</head>
<body>
<div class="header">
    <div class="header-left">
        @include('pdf.partials.brand-identity', ['subtitle' => trim(($company['address'] ?? '') . (!empty($company['email']) ? ' · ' . $company['email'] : ''), ' ·')])
    </div>
    <div class="header-right">
        <div class="doc-label">Proposal</div>
        <div style="font-size:8pt; color:{{ $brandOnDarkMuted }}; margin-top:4px;">Date: {{ now()->format('d M Y') }}</div>
        @if($proposal->expires_at)
        <div style="font-size:8pt; color:{{ $brandOnDarkMuted }};">Valid until: {{ $proposal->expires_at->format('d M Y') }}</div>
        @endif
    </div>
</div>
<div class="accent-bar"></div>

<div class="body">
    <div class="content">{!! \Illuminate\Support\Str::markdown((string) $proposal->content, ['html_input' => 'escape']) !!}</div>

    @if(!empty($company['bank_account_no']) || !empty($company['mpesa_paybill']) || !empty($company['mpesa_till']))
    <div class="pay-box">
        <div class="pay-box-title">Payment Details</div>
        @if(!empty($company['bank_account_no']))
        <div>Bank: {{ $company['bank_name'] ?? '' }}@if(!empty($company['bank_branch'])), {{ $company['bank_branch'] }}@endif · Account name: {{ $company['bank_account_name'] ?? $company['name'] }} · Account no.: {{ $company['bank_account_no'] }}@if(!empty($company['bank_swift'])) · SWIFT: {{ $company['bank_swift'] }}@endif</div>
        @endif
        @if(!empty($company['mpesa_paybill']))
        <div>M-Pesa Paybill: {{ $company['mpesa_paybill'] }}@if(!empty($company['mpesa_account'])) · Account: {{ $company['mpesa_account'] }}@endif</div>
        @endif
        @if(!empty($company['mpesa_till']))
        <div>M-Pesa Buy Goods Till: {{ $company['mpesa_till'] }}</div>
        @endif
    </div>
    @endif
</div>
</body>
</html>
