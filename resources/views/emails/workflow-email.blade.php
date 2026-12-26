@php $company = $company ?? []; @endphp
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>{{ $subject }}</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; line-height: 1.5; color: #1f2937;">
    <div style="border-top: 4px solid {{ $brandColor }}; padding-top: 16px;">
        {!! ($formatted ?? false) ? \Illuminate\Support\Str::markdown($body, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]) : nl2br(e($body)) !!}
    </div>
    @if(!empty($company['name']))
    <div style="margin-top: 24px; padding-top: 12px; border-top: 1px solid #e5e7eb; font-size: 12px; color: #6b7280;">
        {{ $company['name'] }}
    </div>
    @endif
</body>
</html>