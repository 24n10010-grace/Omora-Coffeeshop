<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — InvenKopi OMORA</title>
    <link rel="icon" type="image/jpeg" href="{{ asset('images/omora-logo.jpg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --espresso-950: #1D1309;
            --espresso-900: #291C0E;
            --espresso-800: #6E473B;
            --caramel-600: #6E473B;
            --caramel-500: #A78D78;
            --cream-50: #FAF6F0;
            --cream-100: #E1D4C2;
            --cream-200: #BEB5A9;
            --ink-900: #291C0E;
            --ink-600: #5E473B;
            --ink-400: #877162;
            --danger-bg: #FBECE9;
            --danger-text: #9E2A1F;
            --danger-border: #E8B8B1;
            --success-bg: #E9F3EC;
            --success-text: #255C3E;
            --ease-out: cubic-bezier(0.22, 1, 0.36, 1);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--cream-100);
            color: var(--ink-900);
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1.08fr 1fr;
            overflow-x: hidden;
        }

        /* Left Minimal Editorial Panel */
        .brand-panel {
            position: relative;
            background: radial-gradient(circle at 22% 18%, rgba(110, 71, 59, 0.55) 0%, #291C0E 58%, #1E1409 100%);
            color: #FAF6F0;
            padding: 56px 60px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
        }

        .brand-top {
            display: flex;
            align-items: center;
            gap: 14px;
            position: relative;
            z-index: 2;
        }

        .brand-mark {
            width: 54px;
            height: 54px;
            border-radius: 50%;
            overflow: hidden;
            background: #533322;
            border: 1.5px solid rgba(225, 212, 194, 0.38);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.32);
            flex-shrink: 0;
            transition: transform 0.35s var(--ease-out), border-color 0.25s ease;
        }

        .brand-mark img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .brand-top:hover .brand-mark {
            transform: scale(1.06);
            border-color: rgba(225, 212, 194, 0.72);
        }

        .brand-wordmark strong {
            display: block;
            font-size: 17px;
            font-weight: 800;
            letter-spacing: -0.02em;
        }

        .brand-wordmark span {
            font-size: 11px;
            color: rgba(225, 212, 194, 0.62);
            letter-spacing: 0.1em;
            text-transform: uppercase;
            font-weight: 600;
        }

        .brand-hero {
            position: relative;
            z-index: 2;
            max-width: 440px;
            animation: fadeUp 0.7s var(--ease-out) both;
        }

        .hero-rule {
            width: 40px;
            height: 2px;
            background: #A78D78;
            border-radius: 99px;
            margin-bottom: 26px;
        }

        .brand-hero h1 {
            font-family: 'Instrument Serif', Georgia, serif;
            font-size: 52px;
            font-weight: 400;
            line-height: 1.08;
            letter-spacing: -0.01em;
            margin-bottom: 18px;
            color: #FAF6F0;
        }

        .brand-hero h1 em {
            color: #E1D4C2;
            font-style: italic;
        }

        .brand-hero p {
            font-size: 14.5px;
            line-height: 1.7;
            color: rgba(225, 212, 194, 0.72);
            max-width: 390px;
        }

        .brand-footer {
            position: relative;
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 12px;
            color: rgba(225, 212, 194, 0.45);
            border-top: 1px solid rgba(225, 212, 194, 0.1);
            padding-top: 18px;
        }

        /* Right Form Panel */
        .form-panel {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 32px;
            background: var(--cream-100);
        }

        .login-card {
            width: 100%;
            max-width: 430px;
            background: #FAF6F0;
            border: 1px solid #BEB5A9;
            border-radius: 22px;
            padding: 36px 34px;
            box-shadow: 0 22px 50px rgba(41, 28, 14, 0.12);
            animation: fadeUp 0.65s var(--ease-out) 0.08s both;
        }

        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(16px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .login-header h2 {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--ink-900);
        }

        .login-header p {
            font-size: 13.5px;
            color: var(--ink-600);
            margin-top: 6px;
            line-height: 1.5;
        }

        .alert {
            margin-top: 18px;
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: shake 0.38s ease;
        }

        .alert-danger {
            background: var(--danger-bg);
            color: var(--danger-text);
            border: 1px solid var(--danger-border);
        }

        .alert-success {
            background: var(--success-bg);
            color: var(--success-text);
            border: 1px solid #bde5d0;
            animation: fadeUp 0.3s ease;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-6px); }
            50% { transform: translateX(6px); }
            75% { transform: translateX(-4px); }
        }

        .form-group {
            margin-top: 18px;
        }

        .form-label {
            display: block;
            font-size: 12.5px;
            font-weight: 700;
            color: var(--ink-900);
            margin-bottom: 7px;
        }

        .input-wrap {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-icon {
            position: absolute;
            left: 14px;
            color: var(--ink-400);
            pointer-events: none;
            transition: color 0.2s ease;
        }

        .form-control {
            width: 100%;
            height: 46px;
            padding: 0 42px 0 42px;
            border: 1.5px solid var(--cream-200);
            border-radius: 12px;
            background: var(--cream-50);
            font-family: inherit;
            font-size: 14px;
            font-weight: 500;
            color: var(--ink-900);
            outline: none;
            transition: border-color 0.2s ease, background 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
        }

        .form-control:hover {
            border-color: #d4c6b8;
        }

        .form-control:focus {
            background: #fff;
            border-color: #6E473B;
            box-shadow: 0 0 0 4px rgba(110, 71, 59, 0.15);
        }

        .input-wrap:focus-within .input-icon {
            color: var(--caramel-600);
        }

        .toggle-pass {
            position: absolute;
            right: 10px;
            width: 32px;
            height: 32px;
            border-radius: 8px;
            border: none;
            background: transparent;
            color: var(--ink-400);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s, color 0.2s, transform 0.15s;
        }

        .toggle-pass:hover {
            background: var(--cream-100);
            color: var(--ink-900);
        }

        .toggle-pass:active {
            transform: scale(0.92);
        }

        .form-meta {
            margin-top: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 12.5px;
            color: var(--ink-600);
        }

        .checkbox-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            user-select: none;
        }

        .checkbox-label input {
            accent-color: var(--espresso-800);
            width: 15px;
            height: 15px;
            cursor: pointer;
        }

        .btn-submit {
            margin-top: 22px;
            width: 100%;
            height: 48px;
            border: none;
            border-radius: 13px;
            background: linear-gradient(135deg, #291C0E, #6E473B);
            color: #FAF6F0;
            font-family: inherit;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 10px 22px rgba(41, 28, 14, 0.26);
            transition: transform 0.2s var(--ease-out), box-shadow 0.2s ease, opacity 0.2s ease;
        }

        .btn-submit:hover {
            transform: translateY(-1.5px);
            box-shadow: 0 14px 26px rgba(38, 26, 22, 0.28);
        }

        .btn-submit:active {
            transform: translateY(0) scale(0.985);
        }

        .btn-submit.loading {
            pointer-events: none;
            opacity: 0.85;
        }

        .spinner {
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255, 255, 255, 0.35);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 0.7s linear infinite;
            display: none;
        }

        .btn-submit.loading .spinner {
            display: inline-block;
        }

        .btn-submit.loading .btn-arrow {
            display: none;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Quick Fill Role Pills */
        .quick-roles {
            margin-top: 26px;
            padding-top: 20px;
            border-top: 1px dashed var(--cream-200);
        }

        .quick-roles-title {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--ink-400);
            margin-bottom: 10px;
        }

        .role-pills {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
        }

        .role-pill {
            border: 1.5px solid var(--cream-200);
            background: var(--cream-50);
            border-radius: 11px;
            padding: 9px 10px;
            text-align: left;
            cursor: pointer;
            transition: all 0.22s var(--ease-out);
            font-family: inherit;
        }

        .role-pill:hover {
            border-color: #6E473B;
            background: #fff;
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(110, 71, 59, 0.14);
        }

        .role-pill:active {
            transform: scale(0.96);
        }

        .role-pill.selected {
            border-color: #6E473B;
            background: #EFE6DA;
            box-shadow: 0 0 0 3px rgba(110, 71, 59, 0.14);
        }

        .role-pill strong {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--ink-900);
        }

        .role-pill span {
            display: block;
            font-size: 10.5px;
            color: var(--ink-600);
            margin-top: 2px;
            font-family: 'JetBrains Mono', monospace;
        }

        @media (max-width: 960px) {
            body {
                grid-template-columns: 1fr;
            }
            .brand-panel {
                padding: 32px 24px;
            }
            .brand-hero h1 {
                font-size: 36px;
            }
            .form-panel {
                padding: 28px 18px 40px;
            }
        }
    </style>
</head>
<body>
    <section class="brand-panel">
        <div class="brand-top">
            <div class="brand-mark">
                <img src="{{ asset('images/omora-logo.jpg') }}" alt="OMORA Coffee">
            </div>
            <div class="brand-wordmark">
                <strong>InvenKopi</strong>
                <span>OMORA Coffee</span>
            </div>
        </div>

        <div class="brand-hero">
            <div class="hero-rule"></div>
            <h1>Kendali stok <em>presisi</em> dari biji kopi hingga cup tersaji.</h1>
            <p>
                Sistem inventaris terpusat OMORA untuk pencatatan stok, resep BOM, stock opname, dan analisis variance.
            </p>
        </div>

        <div class="brand-footer">
            <span>OMORA Coffeeshop</span>
            <span>InvenKopi v1.0</span>
        </div>
    </section>

    <section class="form-panel">
        <div class="login-card">
            <div class="login-header">
                <h2>Masuk ke Workspace</h2>
                <p>Gunakan akun terdaftar untuk mengakses operasional dan laporan inventaris OMORA.</p>
            </div>

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            @if (session('status'))
                <div class="alert alert-success" role="status">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('login.submit') }}" id="loginForm">
                @csrf

                <div class="form-group">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-wrap">
                        <span class="input-icon">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </span>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            class="form-control"
                            value="{{ old('username') }}"
                            placeholder="contoh: supervisor_omora"
                            autocomplete="username"
                            required
                            autofocus
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">Kata Sandi</label>
                    <div class="input-wrap">
                        <span class="input-icon">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </span>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Masukkan kata sandi"
                            autocomplete="current-password"
                            required
                        >
                        <button type="button" class="toggle-pass" id="togglePass" aria-label="Tampilkan kata sandi">
                            <svg id="eyeIcon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>

                <div class="form-meta">
                    <label class="checkbox-label">
                        <input type="checkbox" name="remember" value="1">
                        <span>Ingat sesi saya</span>
                    </label>
                    <span>Akses berbasis peran</span>
                </div>

                <button type="submit" class="btn-submit" id="submitBtn">
                    <span class="spinner"></span>
                    <span>Masuk Sistem</span>
                    <svg class="btn-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="5" x2="19" y1="12" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                </button>
            </form>

            <div class="quick-roles">
                <div class="quick-roles-title">Isi Cepat Akun Uji (UAT)</div>
                <div class="role-pills">
                    <button type="button" class="role-pill" data-user="owner_omora" data-pass="password123">
                        <strong>Owner</strong>
                        <span>Michelle</span>
                    </button>
                    <button type="button" class="role-pill" data-user="supervisor_omora" data-pass="password123">
                        <strong>Supervisor</strong>
                        <span>Kirana</span>
                    </button>
                    <button type="button" class="role-pill" data-user="barista_omora" data-pass="password123">
                        <strong>Barista</strong>
                        <span>Grace</span>
                    </button>
                </div>
            </div>
        </div>
    </section>

    <script>
        const usernameInput = document.getElementById('username');
        const passwordInput = document.getElementById('password');
        const togglePass = document.getElementById('togglePass');
        const loginForm = document.getElementById('loginForm');
        const submitBtn = document.getElementById('submitBtn');

        togglePass.addEventListener('click', () => {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            togglePass.innerHTML = isHidden
                ? '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>'
                : '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>';
        });

        document.querySelectorAll('.role-pill').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.role-pill').forEach(b => b.classList.remove('selected'));
                btn.classList.add('selected');
                usernameInput.value = btn.dataset.user;
                passwordInput.value = btn.dataset.pass;
                usernameInput.focus();
            });
        });

        loginForm.addEventListener('submit', () => {
            submitBtn.classList.add('loading');
        });
    </script>
</body>
</html>

