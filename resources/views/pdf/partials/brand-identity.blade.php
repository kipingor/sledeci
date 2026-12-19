@if(!empty($brandLogoUri))
<table style="border-collapse:collapse;margin:0;width:auto;">
    <tr>
        <td style="vertical-align:middle;padding:0 10px 0 0;border:none;background:transparent;">
            <img src="{{ $brandLogoUri }}" alt="{{ $company['name'] ?? 'Company logo' }}" style="max-height:42px;max-width:110px;border-radius:4px;display:block;">
        </td>
        <td style="vertical-align:middle;padding:0;border:none;background:transparent;">
            <div class="company-name">{{ $company['name'] ?? 'Company Name' }}</div>
            @if(!empty($subtitle))
            <div class="company-sub">{{ $subtitle }}</div>
            @endif
        </td>
    </tr>
</table>
@else
<div class="company-name">{{ $company['name'] ?? 'Company Name' }}</div>
@if(!empty($subtitle))
<div class="company-sub">{{ $subtitle }}</div>
@endif
@endif
