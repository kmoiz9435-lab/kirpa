<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Dashboard — General Trading BMS')</title>

    <link rel="stylesheet" href="{{ asset('assets/css/admin.css') }}?v={{ filemtime(public_path('assets/css/admin.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-ui.css') }}">
    @stack('styles')
</head>
<body class="admin-body">
    <div class="app-shell" id="appShell">
        {{-- Mobile / Tablet Backdrop --}}
        <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>

        {{-- Left Navigation Sidebar --}}
        <x-admin.sidebar />

        {{-- Main Workspace Column --}}
        <div class="app-main">
            {{-- Top Navigation Bar --}}
            <x-admin.topbar>
                <x-slot:title>@yield('page_title', 'Dashboard')</x-slot:title>
                <x-slot:subtitle>@yield('page_subtitle', 'General Trading Management')</x-slot:subtitle>
            </x-admin.topbar>

            {{-- Main Content Area --}}
            <main class="app-content" id="mainContent" tabindex="-1">
                <div class="content-container">
                    @yield('content')
                </div>
            </main>

            {{-- Subtle Base Footer --}}
            <footer class="app-footer">
                <div class="footer-inner">
                    <span>&copy; {{ date('Y') }} {{ app(\App\Services\CompanyService::class)->name() }}. All rights reserved.</span>
                    <span class="footer-meta">Powered by ProWave Technologies &middot; +923259385085</span>
                </div>
            </footer>
        </div>
    </div>

    {{-- Toast Notification Region --}}
    <div class="toast-region" id="toastRegion" aria-live="polite" aria-atomic="true"></div>

    <script src="{{ asset('assets/js/admin.js') }}?v={{ filemtime(public_path('assets/js/admin.js')) }}" defer></script>
    @stack('scripts')
</body>
</html>
