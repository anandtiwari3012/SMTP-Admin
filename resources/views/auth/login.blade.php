<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in — {{ $appName ?? config('app.name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}" rel="stylesheet">
</head>
<body class="lv-login">
    <div class="lv-login-card p-4 p-sm-5">
        <div class="d-flex align-items-center gap-2 mb-4">
            <span class="logo" style="width:40px;height:40px;border-radius:11px;display:grid;place-items:center;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-size:19px;">
                <i class="bi bi-shield-lock"></i>
            </span>
            <div>
                <div class="fw-bold" style="font-size:17px">{{ $appName ?? config('app.name') }}</div>
                <div class="text-muted" style="font-size:11.5px">License management console</div>
            </div>
        </div>

        @if($errors->any())
            <div class="alert alert-danger py-2 small">{{ $errors->first() }}</div>
        @endif

        <form method="post" action="{{ route('login.attempt') }}" autocomplete="on">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="email">Email address</label>
                <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password">
            </div>
            <div class="d-flex align-items-center justify-content-between mb-4">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                    <label class="form-check-label small" for="remember">Remember me</label>
                </div>
                <span class="text-muted" style="font-size:11px"><i class="bi bi-lock"></i> Secure session</span>
            </div>
            <button class="btn btn-primary w-100 py-2" type="submit">Sign in</button>
        </form>
        <div class="text-center text-muted mt-4" style="font-size:11px">
            Access is rate limited and every administrative action is audited.
        </div>
    </div>
</body>
</html>
