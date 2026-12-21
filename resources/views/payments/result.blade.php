<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $title }} · {{ $company['name'] ?? config('app.name') }}</title>
<style>
  body { margin: 0; background: #f4f4f5; font-family: Arial, Helvetica, sans-serif; color: #374151; }
  .card { max-width: 440px; margin: 72px auto; background: #fff; border-radius: 8px; padding: 32px; text-align: center; box-shadow: 0 1px 4px rgba(0,0,0,.08); border-top: 4px solid {{ $company['brand_color'] ?? '#F59E0B' }}; }
  h1 { font-size: 20px; margin: 0 0 12px; color: {{ $ok ? '#065f46' : '#991b1b' }}; }
  p { font-size: 14px; line-height: 1.6; margin: 0 0 8px; }
  .muted { color: #6b7280; font-size: 13px; margin-top: 20px; }
</style>
</head>
<body>
  <div class="card">
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    <p class="muted">{{ $company['name'] ?? '' }}@if(!empty($company['email'])) · {{ $company['email'] }}@endif</p>
  </div>
</body>
</html>
