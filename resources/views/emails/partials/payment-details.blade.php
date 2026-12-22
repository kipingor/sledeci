{{-- Bank / M-Pesa details from Company settings → Payments. Needs $company; $reference is optional. --}}
@if(!empty($company['bank_account_no']) || !empty($company['mpesa_paybill']) || !empty($company['mpesa_till']))
<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:14px 18px;margin:16px 0;font-size:13px;color:#374151">
  <p style="margin:0 0 6px;font-weight:bold">How to pay</p>
  @if(!empty($company['bank_account_no']))
  <p style="margin:0 0 4px">
    <strong>Bank transfer:</strong> {{ $company['bank_name'] ?? '' }}@if(!empty($company['bank_branch'])), {{ $company['bank_branch'] }}@endif<br>
    Account name: {{ $company['bank_account_name'] ?? $company['name'] }}<br>
    Account no.: {{ $company['bank_account_no'] }}
    @if(!empty($company['bank_swift']))<br>SWIFT: {{ $company['bank_swift'] }}@endif
  </p>
  @endif
  @if(!empty($company['mpesa_paybill']))
  <p style="margin:6px 0 4px"><strong>M-Pesa Paybill:</strong> {{ $company['mpesa_paybill'] }} &nbsp;|&nbsp; <strong>Account:</strong> {{ $company['mpesa_account'] ?? ($reference ?? '') }}</p>
  @endif
  @if(!empty($company['mpesa_till']))
  <p style="margin:6px 0 4px"><strong>M-Pesa Buy Goods Till:</strong> {{ $company['mpesa_till'] }}</p>
  @endif
  @if(!empty($reference))
  <p style="margin:6px 0 0;color:#6b7280">Please use {{ $reference }} as your payment reference.</p>
  @endif
</div>
@endif
