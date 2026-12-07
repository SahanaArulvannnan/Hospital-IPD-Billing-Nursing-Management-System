<?php
session_start();
require_once 'config.php';

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (empty($username) || empty($password) || empty($confirm)) {
        $error = 'Please fill in all fields.';
    } elseif (strlen($username) < 3 || strlen($username) > 30) {
        $error = 'Username must be between 3 and 30 characters.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $error = 'Username can only contain letters, numbers, and underscores.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $conn = @oci_connect(DB_USERNAME, DB_PASSWORD, DB_TNS);
        if (!$conn) {
            $e = oci_error();
            error_log('DB Connection Error: ' . ($e['message'] ?? ''));
            $error = 'Database connection failed. Please try again.';
        } else {
            // Check if username already exists
            $userCol = defined('DB_USER_COL') ? DB_USER_COL : 'USERNAME';
            $checkSql = 'SELECT COUNT(*) AS CNT FROM ' . DB_TABLE . ' WHERE LOWER(' . $userCol . ') = LOWER(:uname)';
            $stmt = oci_parse($conn, $checkSql);
            oci_bind_by_name($stmt, ':uname', $username);
            oci_execute($stmt);
            $row = oci_fetch_assoc($stmt);
            oci_free_statement($stmt);

            if ($row && $row['CNT'] > 0) {
                $error = 'Username is already taken. Please choose another.';
                oci_close($conn);
            } else {
                // Hash password securely with bcrypt
                $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

                $insertSql = 'INSERT INTO ' . DB_TABLE . ' (' . $userCol . ', PASSWORD) VALUES (:uname, :pword)';
                $insertStmt = oci_parse($conn, $insertSql);
                oci_bind_by_name($insertStmt, ':uname', $username);
                oci_bind_by_name($insertStmt, ':pword', $hashedPassword);

                $exec = @oci_execute($insertStmt, OCI_COMMIT_ON_SUCCESS);
                if ($exec) {
                    oci_free_statement($insertStmt);
                    oci_close($conn);

                    // Automatically log in the user immediately!
                    session_regenerate_id(true);
                    $_SESSION['username']   = $username;
                    $_SESSION['logged_in']  = true;
                    $_SESSION['login_time'] = time();

                    header('Location: dashboard.php');
                    exit;
                } else {
                    $e = oci_error($insertStmt);
                    error_log('Insert user error: ' . ($e['message'] ?? ''));
                    $error = 'Failed to create account. Please try again.';
                    oci_free_statement($insertStmt);
                    oci_close($conn);
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account — Oracle Portal</title>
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
            --success:       #10b981;
            --success-bg:    #ecfdf5;
            --success-border:#a7f3d0;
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
        }

        .panel-right {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 48px;
            background: #f1f5f9;
        }

        .form-card {
            width: 100%;
            max-width: 440px;
            background: var(--white);
            border-radius: 20px;
            padding: 40px;
            box-shadow: var(--card-shadow);
        }

        .form-header {
            margin-bottom: 28px;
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

        .alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 13.5px;
            line-height: 1.5;
            margin-bottom: 20px;
        }

        .alert-error {
            background: var(--danger-bg);
            border: 1px solid var(--danger-border);
            color: #b91c1c;
        }

        .field { margin-bottom: 18px; }

        .field label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-main);
            margin-bottom: 7px;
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
        }

        .input-wrap input {
            width: 100%;
            height: 44px;
            padding: 0 44px;
            border: 1.5px solid var(--border);
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
            color: var(--text-main);
            background: var(--bg-input);
            outline: none;
            transition: border-color .2s, box-shadow .2s;
        }

        .input-wrap input:focus {
            border-color: var(--primary);
            background: var(--white);
            box-shadow: 0 0 0 3.5px var(--primary-glow);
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

        .btn-submit {
            width: 100%;
            height: 46px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 4px 16px rgba(79,110,247,.35);
            transition: opacity .2s;
            margin-top: 8px;
        }

        .btn-submit:hover { opacity: .92; }

        .switch-link {
            text-align: center;
            margin-top: 20px;
            font-size: 13.5px;
            color: var(--text-muted);
        }

        .switch-link a {
            color: var(--primary);
            font-weight: 600;
            text-decoration: none;
        }

        .switch-link a:hover { text-decoration: underline; }

        @media (max-width: 820px) {
            body { grid-template-columns: 1fr; }
            .panel-left { display: none; }
            .panel-right { background: #0a0f2e; padding: 30px 20px; }
        }
    </style>
</head>
<body>

<div class="panel-left">
    <div class="brand-logo">
        <div class="logo-icon">🗄️</div>
        <span>Oracle Portal</span>
    </div>

    <h1>Join the platform with <em>instant access</em></h1>
    <p>Create an account to securely access and manage connected Oracle database resources.</p>

    <div class="features">
        <div class="feature-item">
            <div class="feature-dot">🛡️</div>
            Bcrypt cryptographic password protection
        </div>
        <div class="feature-item">
            <div class="feature-dot">⚡</div>
            Immediate activation into Oracle 19c
        </div>
        <div class="feature-item">
            <div class="feature-dot">🔑</div>
            Secure role-ready schema management
        </div>
    </div>
</div>

<div class="panel-right">
    <div class="form-card">
        <div class="form-header">
            <h2>Create an account</h2>
            <p>Register as a new user in Oracle database</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error" id="server-alert">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endif; ?>

        <form action="register.php" method="POST" id="reg-form">
            <div class="field">
                <label for="username">Username</label>
                <div class="input-wrap">
                    <svg class="field-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                    </svg>
                    <input type="text" id="username" name="username" placeholder="Choose a username" required
                           value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>

            <div class="field">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <svg class="field-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    <input type="password" id="password" name="password" placeholder="Min. 6 characters" required>
                    <button type="button" class="btn-eye" id="toggle-pw" aria-label="Toggle password visibility">
                        <svg id="eye-icon-pw" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="field">
                <label for="confirm_password">Confirm Password</label>
                <div class="input-wrap">
                    <svg class="field-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    <input type="password" id="confirm_password" name="confirm_password" placeholder="Repeat your password" required>
                </div>
            </div>

            <button type="submit" class="btn-submit">Sign Up</button>
        </form>

        <div class="switch-link">
            Already have an account? <a href="login.php">Sign In</a>
        </div>
    </div>
</div>

<script>
    const passInput = document.getElementById('password');
    const toggleBtn = document.getElementById('toggle-pw');
    const eyeIconPw = document.getElementById('eye-icon-pw');

    const eyeOpen = `<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>`;
    const eyeOff  = `<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>`;

    toggleBtn.addEventListener('click', () => {
        const show = passInput.type === 'password';
        passInput.type = show ? 'text' : 'password';
        eyeIconPw.innerHTML = show ? eyeOff : eyeOpen;
    });

    // Clear server error banner as soon as user types
    const serverAlert = document.getElementById('server-alert');
    ['username', 'password', 'confirm_password'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', () => {
                if (serverAlert) serverAlert.style.display = 'none';
            });
        }
    });

    // Prevent re-showing error or resubmission warning upon page refresh
    if (window.history.replaceState) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }
</script>
</body>
</html>
