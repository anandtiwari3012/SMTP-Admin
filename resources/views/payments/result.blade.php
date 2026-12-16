<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — {{ $appName ?? config('app.name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}" rel="stylesheet">
</head>
<body style="background:#f4f6fb;">
<div class="container py-5" style="max-width:620px;">
    <div class="lv-card">
        <div class="lv-card-body p-4 p-sm-5 text-center">
            <div class="mb-3" style="font-size:44px;color:{{ $success ? '#10b981' : '#f59e0b' }};">
                <i class="bi {{ $success ? 'bi-check-circle' : 'bi-info-circle' }}"></i>
            </div>
            <h1 class="h4 fw-bold">{{ $title }}</h1>
            <p class="text-muted">Reference <span class="lv-mono">{{ $reference }}</span></p>
            @if($success)
                <p>Your payment has been confirmed and your license has been updated. You can close this window and return to your WordPress dashboard.</p>
            @else
                <p>{{ $transaction?->status === 'pending' ? 'Your payment is still pending confirmation. The license will update automatically once the provider confirms it.' : 'This payment was not completed. No license changes were applied.' }}</p>
            @endif
            <div class="alert alert-light border small text-start mt-4 mb-0">
                License changes are only applied after the payment provider's signature-verified webhook or a direct server-side payment check. Closing this page does not affect fulfilment.
            </div>
        </div>
    </div>
</div>
</body>
</html>
