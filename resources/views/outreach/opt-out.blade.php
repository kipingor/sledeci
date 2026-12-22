<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Stop emails</title>
    <style>
        body { font-family: system-ui, sans-serif; color: #1f2937; max-width: 32rem; margin: 15vh auto; padding: 0 1.5rem; line-height: 1.5; }
        button { font: inherit; padding: .6rem 1.2rem; border: 0; border-radius: .4rem; background: #1f2937; color: #fff; cursor: pointer; }
    </style>
</head>
<body>
    <main>
        @if ($done)
            <h1>You're opted out</h1>
            <p>We won't email {{ $prospect->company }} again.</p>
        @else
            <h1>Stop emails to {{ $prospect->company }}?</h1>
            <p>Press the button and we won't email you again.</p>
            <form method="post" action="{{ URL::signedRoute('outreach.opt-out.store', ['prospect' => $prospect->id]) }}">
                @csrf
                <button type="submit">Stop emailing us</button>
            </form>
        @endif
    </main>
</body>
</html>
