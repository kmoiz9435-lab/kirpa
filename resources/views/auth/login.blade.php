<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign In — ProWave Technologies</title>
    <style>
        :root {
            --bg: #f4f7fb;
            --surface: #ffffff;
            --text: #0f172a;
            --muted: #64748b;
            --border: #dbe4f0;
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --danger: #dc2626;
            --danger-soft: #fef2f2;
            --radius: 12px;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(180deg, #eef4ff 0%, var(--bg) 100%);
            color: var(--text);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .login-shell {
            width: 100%;
            max-width: 440px;
        }
        .brand {
            text-align: center;
            margin-bottom: 24px;
        }
        .brand-mark {
            width: 56px;
            height: 56px;
            margin: 0 auto 14px;
            border-radius: 16px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 10px 24px rgba(37, 99, 235, 0.28);
        }
        .brand-mark svg { width: 28px; height: 28px; }
        .brand-name {
            margin: 0;
            font-size: 1.7rem;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: #0f172a;
        }
        .brand-sub {
            margin: 6px 0 0;
            font-size: 0.9rem;
            color: var(--muted);
        }
        .login-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 28px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
        }
        .login-card h2 {
            margin: 0 0 6px;
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--text);
        }
        .login-card .lead {
            margin: 0 0 22px;
            font-size: 0.875rem;
            color: var(--muted);
            line-height: 1.5;
        }
        .field { margin-bottom: 16px; }
        .label {
            display: block;
            margin-bottom: 6px;
            font-size: 0.82rem;
            font-weight: 600;
            color: #334155;
        }
        .input {
            width: 100%;
            min-height: 44px;
            padding: 10px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font-size: 0.92rem;
            color: var(--text);
            background: #fff;
            outline: none;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
        }
        .input.is-invalid {
            border-color: #fca5a5;
            background: #fff;
        }

        /* Show / hide password toggle */
        .password-field { position: relative; }
        .password-field .input.has-toggle { padding-right: 44px; }
        .password-toggle {
            position: absolute;
            top: 50%;
            right: 10px;
            transform: translateY(-50%);
            width: 30px;
            height: 30px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 0;
            background: transparent;
            color: #64748b;
            cursor: pointer;
            border-radius: 6px;
            line-height: 1;
        }
        .password-toggle:hover { color: #2563eb; background: rgba(37, 99, 235, 0.08); }
        .password-toggle:focus-visible { outline: 2px solid #2563eb; outline-offset: 1px; }
        .password-toggle svg { width: 18px; height: 18px; display: block; }
        .error {
            margin: 8px 0 0;
            font-size: 0.78rem;
            color: var(--danger);
            line-height: 1.4;
        }
        .alert-error {
            margin-bottom: 16px;
            padding: 11px 13px;
            border-radius: 10px;
            background: var(--danger-soft);
            border: 1px solid #fecaca;
            color: #b91c1c;
            font-size: 0.82rem;
            line-height: 1.45;
        }
        .row-between {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .remember {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.82rem;
            color: #475569;
            cursor: pointer;
        }
        .remember input { width: 16px; height: 16px; accent-color: var(--primary); }
        .btn-primary {
            width: 100%;
            min-height: 46px;
            border: 0;
            border-radius: 10px;
            background: var(--primary);
            color: #fff;
            font-size: 0.92rem;
            font-weight: 700;
            cursor: pointer;
            transition: background-color .15s ease, transform .02s ease;
        }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-primary:active { transform: translateY(1px); }
        .footer-note {
            margin-top: 18px;
            text-align: center;
            font-size: 0.76rem;
            color: #94a3b8;
        }
        @media (max-width: 480px) {
            .login-card { padding: 22px 18px; }
        }
    </style>
</head>
<body>
    <div class="login-shell">
        <div class="brand">
            <div class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
                    <polyline points="3.27 6.96 12 12.01 20.73 6.96" />
                    <line x1="12" y1="22.08" x2="12" y2="12" />
                </svg>
            </div>
            <h1 class="brand-name">ProWave Technologies</h1>
            <p class="brand-sub">General Trading Business Management System</p>
        </div>

        <div class="login-card">
            <h2>Sign in</h2>
            <p class="lead">Enter your email and password to access the workspace.</p>

            @if ($errors->any())
                <div class="alert-error" role="alert">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login.submit') }}" novalidate>
                @csrf

                <div class="field">
                    <label class="label" for="email">Email address</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        class="input @error('email') is-invalid @enderror"
                        value="{{ old('email') }}"
                        autocomplete="username"
                        required
                        autofocus
                        placeholder="you@example.com"
                    >
                    @error('email')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="field">
                    <label class="label" for="password">Password</label>
                    <div class="password-field">
                        <input
                            id="password"
                            name="password"
                            type="password"
                            class="input has-toggle @error('password') is-invalid @enderror"
                            autocomplete="current-password"
                            required
                            placeholder="Enter your password"
                        >
                        <button
                            type="button"
                            class="password-toggle"
                            id="togglePassword"
                            aria-label="Show password"
                            aria-pressed="false"
                            aria-controls="password"
                            title="Show password"
                        >
                            {{-- Single Eye icon; click toggles password visibility --}}
                            <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                        </button>
                    </div>
                    @error('password')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="row-between">
                    <label class="remember">
                        <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                        <span>Remember me</span>
                    </label>
                </div>

                <button type="submit" class="btn-primary">Sign in</button>
            </form>
        </div>

        <p class="footer-note">&copy; {{ date('Y') }} ProWave Technologies. Authorized access only.</p>
    </div>

    <script>
        (function () {
            var input = document.getElementById('password');
            var toggle = document.getElementById('togglePassword');
            if (!input || !toggle) return;

            toggle.addEventListener('click', function () {
                var willShow = input.type === 'password';
                input.type = willShow ? 'text' : 'password';

                // single icon stays; only visibility state + accessibility label toggle
                toggle.setAttribute('aria-pressed', String(willShow));
                toggle.setAttribute('aria-label', willShow ? 'Hide password' : 'Show password');
                toggle.setAttribute('title', willShow ? 'Hide password' : 'Show password');
                input.focus();
            });
        })();
    </script>
</body>
</html>
