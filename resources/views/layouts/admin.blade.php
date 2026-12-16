<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ $appName ?? config('app.name') }}</title>
    <link rel="preconnect" href="https://cdn.jsdelivr.net">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}" rel="stylesheet">
    @stack('head')
</head>
<body>
<div class="lv-shell">
    <div class="lv-backdrop" id="lvBackdrop" hidden></div>

    <aside class="lv-sidebar" id="lvSidebar">
        <div class="lv-sidebar-brand">
            <span class="logo"><i class="bi bi-shield-lock"></i></span>
            <span>{{ $appName ?? config('app.name') }}</span>
        </div>
        @php($user = auth()->user())
        <nav class="lv-nav">
            <div class="lv-nav-title">Overview</div>
            <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                <i class="bi bi-grid-1x2"></i> Dashboard
            </a>

            <div class="lv-nav-title">Manage</div>
            <a href="{{ route('admin.customers.index') }}" class="{{ request()->routeIs('admin.customers.*') ? 'active' : '' }}">
                <i class="bi bi-people"></i> Customers
            </a>
            <a href="{{ route('admin.licenses.index') }}" class="{{ request()->routeIs('admin.licenses.*') || request()->routeIs('admin.activation-keys.*') ? 'active' : '' }}">
                <i class="bi bi-key"></i> Licences &amp; keys
            </a>
            <a href="{{ route('admin.websites.index') }}" class="{{ request()->routeIs('admin.websites.*') ? 'active' : '' }}">
                <i class="bi bi-globe2"></i> Websites
            </a>

            <div class="lv-nav-title">Plans</div>
            <a href="{{ route('admin.plans.index') }}" class="{{ request()->routeIs('admin.plans.*') || request()->routeIs('admin.products.*') ? 'active' : '' }}">
                <i class="bi bi-layers"></i> Plans &amp; features
            </a>

            <div class="lv-nav-title">Billing</div>
            <a href="{{ route('admin.subscriptions.index') }}" class="{{ request()->routeIs('admin.subscriptions.*') ? 'active' : '' }}">
                <i class="bi bi-arrow-repeat"></i> Subscriptions
            </a>
            <a href="{{ route('admin.transactions.index') }}" class="{{ request()->routeIs('admin.transactions.*') ? 'active' : '' }}">
                <i class="bi bi-credit-card"></i> Transactions
            </a>

            <div class="lv-nav-title">System</div>
            <a href="{{ route('admin.api-logs.index') }}" class="{{ request()->routeIs('admin.api-logs.*') || request()->routeIs('admin.activity-logs.*') ? 'active' : '' }}">
                <i class="bi bi-journal-text"></i> Logs
            </a>
            @if($user?->isSuperAdmin())
                <a href="{{ route('admin.settings.index') }}" class="{{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">
                    <i class="bi bi-gear"></i> Settings
                </a>
                <a href="{{ route('admin.users.index') }}" class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                    <i class="bi bi-person-gear"></i> Admin Users
                </a>
            @endif
        </nav>
        <div class="lv-sidebar-foot">
            <div class="mb-1"><i class="bi bi-shield-check"></i> API v1 · signed responses</div>
            <div class="text-truncate">{{ config('app.url') }}/api/{{ config('licensing.api.prefix') }}</div>
        </div>
    </aside>

    <div class="lv-main">
        <header class="lv-topbar">
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-sm btn-light d-lg-none" type="button" data-sidebar-toggle aria-label="Toggle navigation">
                    <i class="bi bi-list"></i>
                </button>
                <div>
                    <h1>@yield('title', 'Dashboard')</h1>
                    <p class="subtitle">@yield('subtitle', '')</p>
                </div>
            </div>
            <div class="d-flex align-items-center gap-3">
                @hasSection('actions')
                    <div class="lv-page-actions d-flex align-items-center gap-2">
                        @yield('actions')
                    </div>
                @endif
                <div class="text-end d-none d-sm-block">
                    <div class="fw-semibold" style="font-size:13px">{{ $user?->name }}</div>
                    <div class="text-muted" style="font-size:11px">{{ $user?->roleLabel() }}</div>
                </div>
                <div class="dropdown">
                    <button class="btn btn-light btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="d-inline-grid place-items-center">{{ strtoupper(substr($user?->name ?? 'A', 0, 1)) }}</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li class="px-3 py-2 border-bottom">
                            <div class="fw-semibold small">{{ $user?->name }}</div>
                            <div class="text-muted" style="font-size:11px">{{ $user?->email }}</div>
                        </li>
                        @if($user?->isSuperAdmin())
                            <li><a class="dropdown-item small" href="{{ route('admin.users.edit', $user) }}"><i class="bi bi-person me-1"></i> My account</a></li>
                        @endif
                        <li>
                            <form method="post" action="{{ route('logout') }}">
                                @csrf
                                <button class="dropdown-item small text-danger" type="submit"><i class="bi bi-box-arrow-right me-1"></i> Sign out</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="lv-content">
            @include('admin.partials.flash')
            @yield('content')
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="{{ asset('js/admin.js') }}"></script>
@stack('scripts')
</body>
</html>
