<?php
// Suppress raw error output — errors are handled gracefully in-page
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors',     '1');

session_start();
require_once __DIR__ . '/config.php';

// Session guard — only authenticated users can access this page
if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php?error=session_expired'); exit;
}
if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time']) > SESSION_TIMEOUT) {
    session_unset(); session_destroy();
    header('Location: login.php?error=session_expired'); exit;
}
$_SESSION['login_time'] = time();
if (isset($_GET['logout'])) { session_unset(); session_destroy(); header('Location: login.php'); exit; }

$username = htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8');
$initials  = strtoupper(substr($username, 0, 2));

// Read session flash messages and immediately clear them so refreshing NEVER redisplays them
$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Registration — Oracle Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary:       #4f6ef7;
            --primary-dark:  #3b55d4;
            --primary-glow:  rgba(79,110,247,.18);
            --danger:        #ef4444;
            --success:       #10b981;
            --text-main:     #0f172a;
            --text-muted:    #64748b;
            --border:        #e2e8f0;
            --border-focus:  #4f6ef7;
            --bg-input:      #f8fafc;
            --bg-page:       #f1f5f9;
            --white:         #ffffff;
            --card-shadow:   0 10px 30px rgba(0,0,0,.06), 0 2px 8px rgba(0,0,0,.04);
            --nav-bg:        linear-gradient(135deg, #0d1b4b, #0a0f2e);
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Inter', system-ui, sans-serif;
            background: var(--bg-page);
            min-height: 100vh;
            color: var(--text-main);
        }

        /* ── Navbar ── */
        .nav {
            position: sticky; top: 0; z-index: 100;
            height: 60px;
            background: var(--nav-bg);
            display: flex; align-items: center; justify-content: space-between;
            padding: 0 32px;
            box-shadow: 0 2px 16px rgba(0,0,0,.3);
        }
        .nav-brand { display: flex; align-items: center; gap: 12px; }
        .nav-logo {
            width: 34px; height: 34px;
            background: linear-gradient(135deg,#4f6ef7,#6b3cf7);
            border-radius: 9px;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-size: 15px; font-weight: 700;
            box-shadow: 0 0 14px rgba(79,110,247,.5);
        }
        .nav-title { font-size: 16px; font-weight: 600; color: #fff; letter-spacing: -.2px; }
        .nav-actions { display: flex; align-items: center; gap: 10px; }
        .user-pill {
            display: flex; align-items: center; gap: 8px;
            background: rgba(255,255,255,.07);
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 20px;
            padding: 4px 12px 4px 5px;
            color: #e2e8f0; font-size: 13px; font-weight: 500;
        }
        .avatar {
            width: 26px; height: 26px;
            background: linear-gradient(135deg,#4f6ef7,#06b6d4);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-size: 10px; font-weight: 700;
        }
        .btn-nav {
            height: 34px; padding: 0 13px;
            background: rgba(255,255,255,.07);
            border: 1px solid rgba(255,255,255,.14);
            border-radius: 8px; color: #cbd5e1;
            font-size: 12.5px; font-weight: 500;
            cursor: pointer; text-decoration: none;
            display: inline-flex; align-items: center; gap: 6px;
            transition: all .18s;
        }
        .btn-nav:hover { background: rgba(255,255,255,.14); color: #fff; }
        .btn-logout:hover { background: rgba(239,68,68,.18); border-color: rgba(239,68,68,.35); color: #fca5a5; }

        /* ── Floating Toast Notification ── */
        .toast-popup {
            position: fixed;
            top: 24px;
            right: 24px;
            z-index: 9999;
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 13px 22px;
            border-radius: 10px;
            color: #fff;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 10px 25px rgba(0,0,0,.15);
            animation: toastSlideIn .3s ease-out forwards;
            cursor: pointer;
            transition: opacity .3s, transform .3s;
        }
        .toast-success {
            background: #10b981;
            box-shadow: 0 8px 24px rgba(16, 185, 129, 0.35);
        }
        .toast-error {
            background: #ef4444;
            box-shadow: 0 8px 24px rgba(239, 68, 68, 0.35);
        }
        .toast-popup svg { flex-shrink: 0; stroke: #fff; }
        @keyframes toastSlideIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* ── Page Layout ── */
        .page-wrap {
            max-width: 860px;
            margin: 36px auto 60px;
            padding: 0 20px;
        }

        /* ── Header ── */
        .page-header {
            text-align: center;
            margin-bottom: 24px;
        }
        .page-header h1 {
            font-size: 26px;
            font-weight: 700;
            color: #1e293b;
            letter-spacing: -0.4px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        /* ── Form Card ── */
        .card {
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 16px;
            box-shadow: var(--card-shadow);
            padding: 36px 40px 32px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px 24px;
        }

        .field-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .field-group label {
            font-size: 12.5px;
            font-weight: 700;
            color: #334155;
            letter-spacing: 0.3px;
            text-transform: uppercase;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .field-group label .required {
            color: var(--danger);
            font-weight: bold;
        }

        .input-row {
            display: flex;
            gap: 8px;
            position: relative;
        }
        .input-wrap {
            position: relative;
            flex: 1;
            display: flex;
            align-items: center;
        }
        .input-wrap svg {
            position: absolute;
            left: 14px;
            color: #94a3b8;
            pointer-events: none;
        }

        input[type="text"],
        input[type="date"],
        input[type="tel"],
        select {
            width: 100%;
            height: 44px;
            padding: 0 14px 0 40px;
            font-family: inherit;
            font-size: 13.5px;
            color: var(--text-main);
            background: var(--bg-input);
            border: 1.5px solid var(--border);
            border-radius: 9px;
            outline: none;
            transition: all .18s;
        }
        select {
            cursor: pointer;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%23334155' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 14px center;
            padding-right: 36px;
        }
        input:focus, select:focus {
            background: var(--white);
            border-color: var(--border-focus);
            box-shadow: 0 0 0 3px var(--primary-glow);
        }

        .btn-search {
            height: 44px;
            padding: 0 18px;
            background: linear-gradient(135deg, #4f6ef7, #3b55d4);
            border: none;
            border-radius: 9px;
            color: #fff;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
            transition: all .18s;
            box-shadow: 0 2px 8px rgba(79, 110, 247, 0.28);
        }
        .btn-search:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(79, 110, 247, 0.38);
        }
        .btn-search:active { transform: translateY(0); }
        .btn-search:disabled {
            background: #94a3b8;
            cursor: not-allowed;
            box-shadow: none;
            transform: none;
        }

        .status-msg {
            font-size: 12px;
            display: none;
            align-items: center;
            gap: 6px;
            font-weight: 500;
            margin-top: 4px;
        }
        .status-msg.visible { display: flex; }
        .status-msg.error { color: #dc2626; }
        .status-msg.loading { color: #4f6ef7; }

        /* ── Actions Cell (Row 5 Right) ── */
        .actions-cell {
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            gap: 12px;
        }
        .actions-divider {
            border-top: 1px solid var(--border);
            width: 100%;
        }
        .actions-group {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 12px;
        }

        .btn-reset {
            height: 42px;
            padding: 0 18px;
            background: #ffffff;
            border: 1.5px solid var(--border);
            border-radius: 9px;
            color: #475569;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            transition: all .18s;
        }
        .btn-reset:hover { background: #f8fafc; color: #1e293b; border-color: #cbd5e1; }

        .btn-submit {
            height: 42px;
            padding: 0 22px;
            background: #0ea571;
            border: none;
            border-radius: 9px;
            color: #fff;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all .18s;
            box-shadow: 0 2px 10px rgba(14, 165, 113, 0.25);
        }
        .btn-submit:hover {
            background: #059669;
            transform: translateY(-1px);
            box-shadow: 0 4px 14px rgba(14, 165, 113, 0.35);
        }
        .btn-submit:active { transform: translateY(0); }

        .spinner {
            display: inline-block;
            width: 14px; height: 14px;
            border: 2px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 0.75s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        @media (max-width: 768px) {
            .card { padding: 24px 20px; }
            .form-grid { grid-template-columns: 1fr; gap: 16px; }
            .actions-cell { margin-top: 12px; }
        }
    </style>
</head>
<body>

<!-- Navigation Bar -->
<nav class="nav">
    <div class="nav-brand">
        <div class="nav-logo">⚡</div>
        <span class="nav-title">Oracle Portal</span>
    </div>
    <div class="nav-actions">
        <div class="user-pill">
            <div class="avatar"><?= $initials ?></div>
            <span><?= $username ?></span>
        </div>
        <a href="dashboard.php" class="btn-nav">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>
            </svg>
            Dashboard
        </a>
        <a href="nursing_report.php" class="btn-nav">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="12" y1="18" x2="12" y2="12"></line>
                <line x1="9" y1="15" x2="15" y2="15"></line>
            </svg>
            Nursing Report
        </a>
        <a href="employee_report.php" class="btn-nav">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
            </svg>
            Excel Reports
        </a>
        <a href="employee_verify.php?logout=1" class="btn-nav btn-logout">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            Sign Out
        </a>
    </div>
</nav>

<!-- Clean Floating Toast Popup (Auto-dismisses; will NOT show on page refresh) -->
<?php if ($flash_success): ?>
    <div id="toastPopup" class="toast-popup toast-success" title="Click to dismiss">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
            <polyline points="22 4 12 14.01 9 11.01"></polyline>
        </svg>
        <span><?= htmlspecialchars($flash_success, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php elseif ($flash_error): ?>
    <div id="toastPopup" class="toast-popup toast-error" title="Click to dismiss">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="12" y1="8" x2="12" y2="12"></line>
            <line x1="12" y1="16" x2="12.01" y2="16"></line>
        </svg>
        <span><?= htmlspecialchars($flash_error, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php endif; ?>

<div class="page-wrap">

    <!-- Header -->
    <div class="page-header">
        <h1>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                <circle cx="9" cy="7" r="4"></circle>
                <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
            </svg>
            Baby Registration
        </h1>
    </div>

    <!-- Main Card -->
    <div class="card">
        <form id="employeeForm" action="save_employee.php" method="POST" novalidate>
            <div class="form-grid">

                <!-- Row 1 Left: EMPLOYEE ID * -->
                <div class="field-group">
                    <label for="employee_id">EMPLOYEE ID <span class="required">*</span></label>
                    <div class="input-row">
                        <div class="input-wrap">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="4" width="18" height="16" rx="3"></rect>
                                <circle cx="9" cy="10" r="2"></circle>
                                <line x1="15" y1="8" x2="17" y2="8"></line>
                                <line x1="15" y1="12" x2="17" y2="12"></line>
                                <line x1="7" y1="16" x2="17" y2="16"></line>
                            </svg>
                            <input 
                                type="text" 
                                id="employee_id" 
                                name="employee_id" 
                                placeholder="Enter Employee ID" 
                                maxlength="25" 
                                required 
                                autocomplete="off"
                            >
                        </div>
                        <button type="button" id="btnSearch" class="btn-search" title="Search Employee Details">
                            <span class="btn-text">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="8"></circle>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                </svg>
                                Search
                            </span>
                            <span class="spinner" style="display: none;"></span>
                        </button>
                    </div>
                    <div id="employeeStatus" class="status-msg"></div>
                </div>

                <!-- Row 1 Right: EMPLOYEE NAME * -->
                <div class="field-group">
                    <label for="employee_name">EMPLOYEE NAME <span class="required">*</span></label>
                    <div class="input-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                        <input 
                            type="text" 
                            id="employee_name" 
                            name="employee_name" 
                            placeholder="Enter Employee Name" 
                            required
                        >
                    </div>
                </div>

                <!-- Row 2 Left: FIRST NAME * -->
                <div class="field-group">
                    <label for="first_name">FIRST NAME <span class="required">*</span></label>
                    <div class="input-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                        <input type="text" id="first_name" name="first_name" placeholder="First Name" required>
                    </div>
                </div>

                <!-- Row 2 Right: DOB * -->
                <div class="field-group">
                    <label for="dob">DOB <span class="required">*</span></label>
                    <div class="input-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                        <input type="date" id="dob" name="dob" required>
                    </div>
                </div>

                <!-- Row 3 Left: GENDER * -->
                <div class="field-group">
                    <label for="gender">GENDER <span class="required">*</span></label>
                    <div class="input-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"></circle>
                            <path d="M12 8v8"></path>
                            <path d="M8 12h8"></path>
                        </svg>
                        <select id="gender" name="gender" required>
                            <option value="">— Select Gender —</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>

                <!-- Row 3 Right: TITLE * -->
                <div class="field-group">
                    <label for="title">TITLE <span class="required">*</span></label>
                    <div class="input-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
                        </svg>
                        <select id="title" name="title" required>
                            <option value="">— Select Title —</option>
                            <option value="Mr">Mr</option>
                            <option value="Mrs">Mrs</option>
                            <option value="Ms">Ms</option>
                        </select>
                    </div>
                </div>

                <!-- Row 4 Left: CONTACT NUMBER 1 * -->
                <div class="field-group">
                    <label for="contact_number">CONTACT NUMBER 1 <span class="required">*</span></label>
                    <div class="input-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                        </svg>
                        <input type="tel" id="contact_number" name="contact_number" placeholder="Phone or mobile number" maxlength="15" required>
                    </div>
                </div>

                <!-- Row 4 Right: RELATION * -->
                <div class="field-group">
                    <label for="relation">RELATION <span class="required">*</span></label>
                    <div class="input-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                        <select id="relation" name="relation" required>
                            <option value="">— Select Relation —</option>
                            <option value="Son 1">Son 1</option>
                            <option value="Son 2">Son 2</option>
                            <option value="Daughter 1">Daughter 1</option>
                            <option value="Daughter 2">Daughter 2</option>
                        </select>
                    </div>
                </div>

                <!-- Row 5 Left: CIVIL STATUS * -->
                <div class="field-group">
                    <label for="civil_status">CIVIL STATUS <span class="required">*</span></label>
                    <div class="input-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                        </svg>
                        <select id="civil_status" name="civil_status" required>
                            <option value="">— Select Civil Status —</option>
                            <option value="Single">Single</option>
                            <option value="Married">Married</option>
                            <option value="Divorced">Divorced</option>
                            <option value="Widowed">Widowed</option>
                        </select>
                    </div>
                </div>

                <!-- Row 5 Right: Buttons Divider & Action Buttons -->
                <div class="actions-cell">
                    <div class="actions-divider"></div>
                    <div class="actions-group">
                        <button type="button" id="btnReset" class="btn-reset">Clear</button>
                        <button type="submit" id="btnSubmit" class="btn-submit">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                                <polyline points="17 21 17 13 7 13 7 21"></polyline>
                                <polyline points="7 3 7 8 15 8"></polyline>
                            </svg>
                            Register Baby
                        </button>
                    </div>
                </div>

            </div>
        </form>
    </div>

</div>

<script>
(function() {
    'use strict';

    // Remove any lingering URL parameters (?success=..., ?err=...) to prevent message redisplay on browser reload
    if (window.history.replaceState && window.location.search) {
        const cleanUrl = window.location.protocol + "//" + window.location.host + window.location.pathname;
        window.history.replaceState({ path: cleanUrl }, '', cleanUrl);
    }

    // Auto-dismiss floating toast popup after 3 seconds
    const toast = document.getElementById('toastPopup');
    if (toast) {
        const timer = setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(-15px)';
            setTimeout(() => toast.remove(), 350);
        }, 3000);

        toast.addEventListener('click', () => {
            clearTimeout(timer);
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 250);
        });
    }

    const employeeIdInput      = document.getElementById('employee_id');
    const employeeNameInput    = document.getElementById('employee_name');
    const contactNumberInput   = document.getElementById('contact_number');
    const btnSearch            = document.getElementById('btnSearch');
    const btnText              = btnSearch.querySelector('.btn-text');
    const spinner              = btnSearch.querySelector('.spinner');
    const employeeStatus       = document.getElementById('employeeStatus');
    const btnReset             = document.getElementById('btnReset');
    const form                 = document.getElementById('employeeForm');

    let debounceTimer = null;
    let lastFetched = '';

    // Automatically uppercase Employee ID and search name as user types
    employeeIdInput.addEventListener('input', function() {
        this.value = this.value.toUpperCase();
        clearTimeout(debounceTimer);
        const val = this.value.trim();

        if (val === '') {
            hideStatus();
            employeeNameInput.value = '';
            lastFetched = '';
            return;
        }

        // Auto-fetch employee name after 500ms debounce
        if (val.length >= 2 && val !== lastFetched) {
            debounceTimer = setTimeout(() => {
                fetchEmployeeName(val);
            }, 500);
        }
    });

    // Also search on blur
    employeeIdInput.addEventListener('blur', function() {
        const val = this.value.trim();
        if (val.length >= 2 && val !== lastFetched) {
            fetchEmployeeName(val);
        }
    });

    // Search on Enter key
    employeeIdInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            btnSearch.click();
        }
    });

    // Search button click
    btnSearch.addEventListener('click', function() {
        const val = employeeIdInput.value.trim();
        if (!val) {
            showStatus('error', 'Please enter an Employee ID.');
            employeeIdInput.focus();
            return;
        }
        fetchEmployeeName(val);
    });

    function showStatus(type, message) {
        employeeStatus.className = 'status-msg visible ' + type;
        let icon = '';
        if (type === 'error') {
            icon = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
        } else {
            icon = '<span class="spinner" style="border-color: rgba(79,110,247,.3); border-top-color: #4f6ef7; width: 12px; height: 12px;"></span>';
        }
        employeeStatus.innerHTML = icon + '<span>' + message + '</span>';
    }

    function hideStatus() {
        employeeStatus.className = 'status-msg';
        employeeStatus.innerHTML = '';
    }

    function setLoading(isLoading) {
        btnSearch.disabled = isLoading;
        if (isLoading) {
            btnText.style.display = 'none';
            spinner.style.display = 'inline-block';
        } else {
            btnText.style.display = 'inline-flex';
            spinner.style.display = 'none';
        }
    }

    function fetchEmployeeName(id) {
        setLoading(true);
        hideStatus();

        fetch('api_fetch_employee.php?employee_id=' + encodeURIComponent(id))
            .then(res => res.json())
            .then(data => {
                setLoading(false);
                lastFetched = id;

                if (!data.success) {
                    showStatus('error', data.error || 'Error searching employee.');
                    return;
                }

                if (data.found) {
                    // Populate Employee Name from NGES_HIS_PERSON
                    employeeNameInput.value = data.employee_name || '';

                    // Populate Contact Number 1 if available and field is still empty
                    if (data.contact_number && data.contact_number.trim() !== '') {
                        contactNumberInput.value = data.contact_number.trim();
                        // Subtle green highlight on contact number
                        contactNumberInput.style.borderColor = '#10b981';
                        contactNumberInput.style.background = '#ecfdf5';
                        setTimeout(() => {
                            contactNumberInput.style.borderColor = '';
                            contactNumberInput.style.background = '';
                        }, 1000);
                    }

                    hideStatus();

                    // Subtle highlight on employee name
                    employeeNameInput.style.borderColor = '#10b981';
                    employeeNameInput.style.background = '#ecfdf5';
                    setTimeout(() => {
                        employeeNameInput.style.borderColor = '';
                        employeeNameInput.style.background = '';
                    }, 1000);

                } else {
                    employeeNameInput.value = '';
                    contactNumberInput.value = '';
                    showStatus('error', data.message || `Employee ID "${id}" not found in NGES_HIS_PERSON.`);
                }
            })
            .catch(err => {
                setLoading(false);
                showStatus('error', 'Network or server error while connecting to database.');
                console.error(err);
            });
    }

    // Reset button
    btnReset.addEventListener('click', function() {
        form.reset();
        hideStatus();
        lastFetched = '';
        employeeIdInput.focus();
    });

    // Form submit validation: ensure ALL fields are mandatory
    form.addEventListener('submit', function(e) {
        const requiredFields = [
            { id: 'employee_id', label: 'Employee ID' },
            { id: 'employee_name', label: 'Employee Name' },
            { id: 'first_name', label: 'First Name' },
            { id: 'dob', label: 'DOB' },
            { id: 'gender', label: 'Gender' },
            { id: 'title', label: 'Title' },
            { id: 'contact_number', label: 'Contact Number 1' },
            { id: 'relation', label: 'Relation' },
            { id: 'civil_status', label: 'Civil Status' }
        ];

        for (const item of requiredFields) {
            const input = document.getElementById(item.id);
            if (!input || !input.value.trim()) {
                e.preventDefault();
                input.focus();
                input.style.borderColor = '#ef4444';
                setTimeout(() => { input.style.borderColor = ''; }, 2500);
                return;
            }
        }
    });

})();
</script>

</body>
</html>
