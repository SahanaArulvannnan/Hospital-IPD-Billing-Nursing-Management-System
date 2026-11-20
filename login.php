<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — Oracle Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary:       #4f6ef7;
            --primary-dark:  #3b55d4;
            --primary-glow:  rgba(79,110,247,.18);
            --danger:        #ef4444;
            --danger-bg:     #fef2f2;
            --danger-border: #fecaca;
            --text-main:     #0f172a;
            --text-muted:    #64748b;
            --border:        #e2e8f0;
            --bg-input:      #f8fafc;
            --white:         #ffffff;
            --card-shadow:   0 24px 64px rgba(0,0,0,.28);
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Inter', system-ui, sans-serif;
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: #0a0f1e;
        }

        /* ─── Left panel ─────────────────────────────── */
        .panel-left {
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 60px 64px;
            background: linear-gradient(145deg, #0d1b4b 0%, #0a0f2e 60%, #060912 100%);
            overflow: hidden;
        }

        .panel-left::before {
            content: '';
            position: absolute;
            top: -120px; left: -120px;
            width: 420px; height: 420px;
            background: radial-gradient(circle, rgba(79,110,247,.25) 0%, transparent 70%);
            pointer-events: none;
        }

        .panel-left::after {
            content: '';
            position: absolute;
            bottom: -80px; right: -80px;
            width: 320px; height: 320px;
            background: radial-gradient(circle, rgba(99,60,247,.2) 0%, transparent 70%);
            pointer-events: none;
        }

        .brand-logo {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 64px;
        }

        .brand-logo .logo-icon {
            width: 46px; height: 46px;
            background: linear-gradient(135deg, #4f6ef7, #6b3cf7);
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 22px;
            flex-shrink: 0;
            box-shadow: 0 4px 16px rgba(79,110,247,.4);
        }

        .brand-logo span {
            font-size: 18px;
            font-weight: 700;
            color: #fff;
            letter-spacing: .3px;
        }

        .panel-left h1 {
            font-size: 38px;
            font-weight: 700;
            line-height: 1.2;
            color: #fff;
            margin-bottom: 20px;
            letter-spacing: -.5px;
        }

        .panel-left h1 em {
            font-style: normal;
            background: linear-gradient(90deg,#4f6ef7,#a78bfa);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .panel-left p {
            font-size: 15px;
            color: rgba(255,255,255,.55);
            line-height: 1.75;
            max-width: 360px;
            margin-bottom: 52px;
        }

        .features {
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 14px;
            color: rgba(255,255,255,.75);
            font-size: 14px;
            font-weight: 500;
        }

        .feature-dot {
            width: 36px; height: 36px;
            background: rgba(255,255,255,.07);
            border: 1px solid rgba(255,255,255,.1);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 16px;
            flex-shrink: 0;
        }

        /* ─── Right panel (form) ─────────────────────── */
        .panel-right {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 48px;
            background: #f1f5f9;
        }

        .form-card {
            width: 100%;
            max-width: 420px;
            background: var(--white);
            border-radius: 20px;
            padding: 44px 40px;
            box-shadow: var(--card-shadow);
        }

        .form-header {
            margin-bottom: 32px;
        }

        .form-header h2 {
            font-size: 24px;
            font-weight: 700;
            color: var(--text-main);
            margin-bottom: 6px;
            letter-spacing: -.3px;
        }

        .form-header p {
            font-size: 14px;
            color: var(--text-muted);
        }

        /* Alert */
        .alert {
            display: none;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 13.5px;
            line-height: 1.5;
            margin-bottom: 22px;
        }
        .alert.show { display: flex; }
        .alert-error {
            background: var(--danger-bg);
            border: 1px solid var(--danger-border);
            color: #b91c1c;
        }
        .alert svg { flex-shrink: 0; margin-top: 2px; }

        /* Input group */
        .field { margin-bottom: 20px; }

        .field label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-main);
            margin-bottom: 7px;
            letter-spacing: .1px;
        }

        .input-wrap {
            position: relative;
        }

        .input-wrap svg.field-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            pointer-events: none;
            transition: color .2s;
        }

        .input-wrap input {
            width: 100%;
            height: 46px;
            padding: 0 44px;
            border: 1.5px solid var(--border);
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
            color: var(--text-main);
            background: var(--bg-input);
            outline: none;
            transition: border-color .2s, box-shadow .2s, background .2s;
        }

        .input-wrap input::placeholder { color: #b0bec5; }

        .input-wrap input:focus {
            border-color: var(--primary);
            background: var(--white);
            box-shadow: 0 0 0 3.5px var(--primary-glow);
        }

        .input-wrap input:focus + .field-icon,
        .input-wrap:focus-within svg.field-icon { color: var(--primary); }

        .input-wrap input.err {
            border-color: var(--danger);
            background: var(--danger-bg);
        }

        .btn-eye {
            position: absolute;
            right: 12px; top: 50%;
            transform: translateY(-50%);
            background: none; border: none;
            cursor: pointer; color: #94a3b8;
            padding: 4px; border-radius: 6px;
            display: flex; align-items: center;
            transition: color .2s;
        }
        .btn-eye:hover { color: var(--primary); }

        /* Forgot link */
        .row-forgot {
            display: flex;
            justify-content: flex-end;
            margin-top: -12px;
            margin-bottom: 24px;
        }
        .row-forgot a {
            font-size: 12.5px;
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
        }
        .row-forgot a:hover { text-decoration: underline; }

        /* Submit button */
        .btn-submit {
            width: 100%;
            height: 46px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            letter-spacing: .2px;
            box-shadow: 0 4px 16px rgba(79,110,247,.35);
            transition: opacity .2s, transform .1s, box-shadow .2s;
            display: flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn-submit:hover { opacity: .92; box-shadow: 0 6px 24px rgba(79,110,247,.45); }
        .btn-submit:active { transform: scale(.98); }
        .btn-submit:disabled { opacity: .6; cursor: not-allowed; transform: none; }

        /* Spinner */
        .spinner {
            display: none;
            width: 18px; height: 18px;
            border: 2.5px solid rgba(255,255,255,.35);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin .7s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* Divider */
        .divider {
            text-align: center;
            margin: 24px 0;
            position: relative;
            font-size: 12px;
            color: var(--text-muted);
        }
        .divider::before, .divider::after {
            content: '';
            position: absolute;
            top: 50%;
            width: calc(50% - 24px);
            height: 1px;
            background: var(--border);
        }
        .divider::before { left: 0; }
        .divider::after { right: 0; }

        /* Footer */
        .form-footer {
            margin-top: 28px;
            padding-top: 22px;
            border-top: 1px solid var(--border);
            text-align: center;
            font-size: 12px;
            color: var(--text-muted);
        }

        /* Responsive */
        @media (max-width: 820px) {
            body { grid-template-columns: 1fr; }
            .panel-left { display: none; }
            .panel-right { background: linear-gradient(145deg, #0d1b4b, #0a0f2e); padding: 30px 20px; }
            .form-card { box-shadow: 0 12px 40px rgba(0,0,0,.3); }
        }
    </style>
</head>
<body>

<!-- ── Left branding panel ───────────────────────────── -->
<div class="panel-left">
    <div class="brand-logo">
        <div class="logo-icon">🗄️</div>
        <span>Oracle Portal</span>
    </div>

    <h1>Secure database<br>access for <em>your team</em></h1>
    <p>Connect to your Oracle database with enterprise-grade authentication and session management.</p>

    <div class="features">
        <div class="feature-item">
            <div class="feature-dot">🔒</div>
            Encrypted sessions with automatic timeout
        </div>
        <div class="feature-item">
            <div class="feature-dot">🛡️</div>
            SQL injection–proof parameterized queries
        </div>
        <div class="feature-item">
            <div class="feature-dot">⚡</div>
            Real-time Oracle 19c connectivity
        </div>
    </div>
</div>

<!-- ── Right form panel ──────────────────────────────── -->
<div class="panel-right">
    <div class="form-card">

        <div class="form-header">
            <h2>Welcome back</h2>
            <p>Sign in to access the Oracle database portal</p>
        </div>

        <?php
        if (!empty($_GET['registered'])) {
            echo '<div class="alert" style="background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; display:flex;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    <span>Account created successfully! You can now sign in.</span>
                  </div>';
        }

        $errorMessages = [
            'invalid_password' => 'Incorrect password. Please check and try again.',
            'user_not_found'   => 'No account found with that username.',
            'missing_fields'   => 'Please enter both your username and password.',
            'db_error'         => 'Unable to reach the database. Please try again shortly.',
            'session_expired'  => 'Your session expired. Please sign in again.',
        ];
        if (!empty($_GET['error'])) {
            $key = $_GET['error'];
            $msg = isset($errorMessages[$key])
                 ? $errorMessages[$key]
                 : htmlspecialchars($key, ENT_QUOTES, 'UTF-8');
            echo '<div class="alert alert-error show" id="server-alert">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                      <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                    <span>' . $msg . '</span>
                  </div>';
        }
        ?>

        <form id="login-form" action="authenticate.php" method="POST" novalidate>

            <!-- JS inline error -->
            <div class="alert alert-error" id="js-alert">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                  <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <span id="js-alert-msg"></span>
            </div>

            <!-- Username -->
            <div class="field">
                <label for="username">Username</label>
                <div class="input-wrap">
                    <svg class="field-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                    </svg>
                    <input type="text" id="username" name="username"
                           placeholder="Enter your username"
                           autocomplete="username"
                           value="<?= htmlspecialchars($_GET['u'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>

            <!-- Password -->
            <div class="field">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <svg class="field-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    <input type="password" id="password" name="password"
                           placeholder="Enter your password"
                           autocomplete="current-password">
                    <button type="button" class="btn-eye" id="toggle-pw" aria-label="Toggle password visibility">
                        <svg id="eye-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                          <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="row-forgot" style="justify-content: space-between;">
                <a href="register.php" style="color: var(--primary); font-weight: 600;">Create an account</a>
                <a href="#">Forgot password?</a>
            </div>

            <button type="submit" class="btn-submit" id="submit-btn">
                <span id="btn-label">Sign In</span>
                <div class="spinner" id="spinner"></div>
            </button>
        </form>

        <div class="form-footer">
            Oracle Database Portal &mdash; Authorized Users Only &mdash; &copy; <?= date('Y') ?>
        </div>
    </div>
</div>

<script>
    const form    = document.getElementById('login-form');
    const userEl  = document.getElementById('username');
    const passEl  = document.getElementById('password');
    const alert   = document.getElementById('js-alert');
    const alertMsg= document.getElementById('js-alert-msg');
    const btn     = document.getElementById('submit-btn');
    const label   = document.getElementById('btn-label');
    const spinner = document.getElementById('spinner');
    const togglePw= document.getElementById('toggle-pw');
    const eyeIcon = document.getElementById('eye-icon');

    const eyeOpen = `<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>`;
    const eyeOff  = `<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>`;

    togglePw.addEventListener('click', () => {
        const show = passEl.type === 'password';
        passEl.type = show ? 'text' : 'password';
        eyeIcon.innerHTML = show ? eyeOff : eyeOpen;
    });

    // Clean query parameters from address bar immediately so refreshing (F5) will NOT re-trigger the error
    if (window.history.replaceState && (window.location.search.includes('error') || window.location.search.includes('registered'))) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }

    const serverAlert = document.getElementById('server-alert');
    [userEl, passEl].forEach(el => el.addEventListener('input', () => {
        el.classList.remove('err');
        alert.classList.remove('show');
        if (serverAlert) {
            serverAlert.style.display = 'none';
        }
    }));

    form.addEventListener('submit', e => {
        const u = userEl.value.trim();
        const p = passEl.value;
        if (!u)        return e.preventDefault(), showErr(userEl, 'Please enter your username.');
        if (p.length < 4) return e.preventDefault(), showErr(passEl, 'Password must be at least 4 characters.');

        btn.disabled   = true;
        label.textContent = 'Signing in…';
        spinner.style.display = 'block';
    });

    function showErr(el, msg) {
        el.classList.add('err');
        el.focus();
        alertMsg.textContent = msg;
        alert.classList.add('show');
    }
</script>
</body>
</html>
