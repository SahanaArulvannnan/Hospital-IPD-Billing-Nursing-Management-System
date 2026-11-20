<?php
session_start();
require_once 'config.php';

if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php?error=session_expired'); exit;
}
if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time']) > SESSION_TIMEOUT) {
    session_unset(); session_destroy();
    header('Location: login.php?error=session_expired'); exit;
}
$_SESSION['login_time'] = time();
if (isset($_GET['logout'])) { session_unset(); session_destroy(); header('Location: login.php'); exit; }

$username  = htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8');
$loginTime = date('d M Y, h:i A', $_SESSION['login_time']);
$initials  = strtoupper(substr($username, 0, 2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Oracle Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #4f6ef7;
            --primary-dark: #3b55d4;
            --bg: #f1f5f9;
            --white: #fff;
            --border: #e2e8f0;
            --text: #0f172a;
            --muted: #64748b;
            --card-shadow: 0 2px 12px rgba(0,0,0,.07);
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', system-ui, sans-serif; background: var(--bg); min-height: 100vh; color: var(--text); }

        /* ── Navbar ── */
        .nav {
            position: sticky; top: 0; z-index: 100;
            height: 60px;
            background: linear-gradient(135deg, #0d1b4b, #0a0f2e);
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
            font-size: 16px;
        }
        .nav-brand span { font-size: 16px; font-weight: 700; color: #fff; letter-spacing: .2px; }
        .nav-right { display: flex; align-items: center; gap: 16px; }
        .nav-avatar {
            width: 34px; height: 34px;
            background: linear-gradient(135deg,#4f6ef7,#a78bfa);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 13px; font-weight: 700; color: #fff; letter-spacing: .5px;
        }
        .nav-name { font-size: 13.5px; font-weight: 500; color: rgba(255,255,255,.8); }
        .btn-logout {
            height: 32px; padding: 0 16px;
            background: rgba(255,255,255,.1);
            border: 1px solid rgba(255,255,255,.2);
            border-radius: 7px;
            color: #fff; font-size: 13px; font-weight: 500; font-family: inherit;
            cursor: pointer; text-decoration: none; display: flex; align-items: center; gap: 6px;
            transition: background .2s;
        }
        .btn-logout:hover { background: rgba(255,255,255,.2); }

        /* ── Layout ── */
        .container { max-width: 1080px; margin: 36px auto; padding: 0 24px; }

        /* ── Welcome ── */
        .welcome {
            background: linear-gradient(135deg, var(--primary), #6b3cf7);
            border-radius: 16px;
            padding: 30px 36px;
            margin-bottom: 28px;
            display: flex; align-items: center; justify-content: space-between;
            box-shadow: 0 8px 28px rgba(79,110,247,.3);
            overflow: hidden;
            position: relative;
        }
        .welcome::before {
            content: '';
            position: absolute; right: -60px; top: -60px;
            width: 220px; height: 220px;
            background: rgba(255,255,255,.06);
            border-radius: 50%;
        }
        .welcome-text h1 { font-size: 24px; font-weight: 700; color: #fff; margin-bottom: 6px; }
        .welcome-text p  { font-size: 14px; color: rgba(255,255,255,.7); }
        .welcome-badge {
            background: rgba(255,255,255,.15);
            border: 1px solid rgba(255,255,255,.25);
            border-radius: 10px;
            padding: 10px 18px;
            text-align: center;
        }
        .welcome-badge .badge-label { font-size: 11px; color: rgba(255,255,255,.6); text-transform: uppercase; letter-spacing: .8px; }
        .welcome-badge .badge-val   { font-size: 16px; font-weight: 700; color: #fff; margin-top: 3px; }

        /* ── Stats grid ── */
        .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; margin-bottom: 28px; }
        .stat-card {
            background: var(--white);
            border-radius: 14px;
            padding: 22px 24px;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border);
            display: flex; align-items: center; gap: 16px;
        }
        .stat-icon {
            width: 48px; height: 48px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 22px; flex-shrink: 0;
        }
        .stat-icon.blue   { background: #eff6ff; }
        .stat-icon.green  { background: #f0fdf4; }
        .stat-icon.purple { background: #faf5ff; }
        .stat-body h3 { font-size: 22px; font-weight: 700; color: var(--text); }
        .stat-body p  { font-size: 12px; color: var(--muted); margin-top: 2px; font-weight: 500; }

        /* ── Bottom grid ── */
        .bottom-grid { display: grid; grid-template-columns: 1.2fr 1fr; gap: 18px; }

        /* ── Info card ── */
        .info-card {
            background: var(--white);
            border-radius: 14px;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border);
            overflow: hidden;
        }
        .card-head {
            padding: 18px 24px;
            border-bottom: 1px solid var(--border);
            font-size: 14px; font-weight: 600; color: var(--text);
            display: flex; align-items: center; gap: 8px;
        }
        .card-head .dot { width: 8px; height: 8px; border-radius: 50%; background: #22c55e; flex-shrink: 0; box-shadow: 0 0 0 3px #dcfce7; }
        .info-row {
            display: flex; justify-content: space-between; align-items: center;
            padding: 13px 24px;
            border-bottom: 1px solid #f8fafc;
            font-size: 13.5px;
        }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: var(--muted); font-weight: 500; }
        .info-val   { color: var(--text); font-weight: 600; }
        .badge-pill {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 3px 10px; border-radius: 20px;
            font-size: 12px; font-weight: 600;
            background: #dcfce7; color: #15803d;
        }
        .badge-pill::before { content: '●'; font-size: 8px; }

        /* ── Session card ── */
        .session-card {
            background: var(--white);
            border-radius: 14px;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border);
            overflow: hidden;
        }
        .countdown-wrap {
            padding: 28px 24px;
            text-align: center;
        }
        .countdown-ring {
            width: 100px; height: 100px;
            margin: 0 auto 16px;
            position: relative;
        }
        .countdown-ring svg { transform: rotate(-90deg); }
        .countdown-ring .bg  { fill: none; stroke: #f1f5f9; stroke-width: 8; }
        .countdown-ring .bar { fill: none; stroke: var(--primary); stroke-width: 8; stroke-linecap: round;
                                stroke-dasharray: 283; transition: stroke-dashoffset .9s linear; }
        .ring-label {
            position: absolute; inset: 0;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
        }
        .ring-time  { font-size: 20px; font-weight: 700; color: var(--text); line-height: 1; }
        .ring-sub   { font-size: 10px; color: var(--muted); margin-top: 3px; text-transform: uppercase; letter-spacing: .5px; }
        .session-meta { font-size: 13px; color: var(--muted); line-height: 1.6; }
        .session-meta span { display: block; }
        .session-meta strong { color: var(--text); }
    </style>
</head>
<body>

<nav class="nav">
    <div class="nav-brand">
        <div class="nav-logo">🗄️</div>
        <span>Oracle Portal</span>
    </div>
    <div class="nav-right">
        <div class="nav-avatar"><?= $initials ?></div>
        <span class="nav-name"><?= $username ?></span>
        <a href="nursing_report.php" class="btn-logout" style="background: rgba(79,110,247,0.3); border-color: rgba(79,110,247,0.5); color: #93c5fd;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="12" y1="18" x2="12" y2="12"></line>
                <line x1="9" y1="15" x2="15" y2="15"></line>
            </svg>
            Nursing Report
        </a>
        <a href="employee_verify.php" class="btn-logout" style="background: rgba(16,185,129,0.25); border-color: rgba(16,185,129,0.4);">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 3H8a1 1 0 0 0-1 1v3h10V4a1 1 0 0 0-1-1z"/>
            </svg>
            Employee Registration
        </a>
        <a href="employee_report.php" class="btn-logout" style="background: rgba(16,124,65,0.25); border-color: rgba(16,124,65,0.45); color: #86efac;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
            </svg>
            Excel Reports
        </a>
        <a href="register.php" class="btn-logout" style="background: rgba(79,110,247,0.3); border-color: rgba(79,110,247,0.5);">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/>
            </svg>
            + New User
        </a>
        <a href="dashboard.php?logout=1" class="btn-logout">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            Sign Out
        </a>
    </div>
</nav>

<div class="container">

    <!-- Welcome banner -->
    <div class="welcome">
        <div class="welcome-text">
            <h1>Good <?= (date('H') < 12) ? 'morning' : ((date('H') < 17) ? 'afternoon' : 'evening') ?>, <?= $username ?> 👋</h1>
            <p>Welcome to the Oracle Healthcare Portal.</p>
        </div>
        <div class="welcome-badge">
            <div class="badge-label">Session Time</div>
            <div class="badge-val" id="elapsed-display">0:00</div>
        </div>
    </div>

    <!-- Stats -->
    <div class="stats">
        <div class="stat-card">
            <div class="stat-icon green">✅</div>
            <div class="stat-body"><h3>Active</h3><p>Session Status</p></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon blue">🗄️</div>
            <div class="stat-body"><h3>orcl</h3><p>Connected Database</p></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon purple">⏳</div>
            <div class="stat-body"><h3 id="remaining-min">30m</h3><p>Session Remaining</p></div>
        </div>
    </div>

    <!-- Nursing Billing Form & Excel Generator Card -->
    <div style="background: var(--white); border-radius: 14px; padding: 24px 28px; box-shadow: var(--card-shadow); border: 1px solid var(--border); margin-bottom: 24px;">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; flex-wrap: wrap; gap: 12px; border-bottom: 1px solid var(--border); padding-bottom: 14px;">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div style="width: 44px; height: 44px; border-radius: 12px; background: #eff6ff; display: flex; align-items: center; justify-content: center; font-size: 22px;">
                    🏥
                </div>
                <div>
                    <h3 style="font-size: 16px; font-weight: 700; color: var(--text);">Nursing IPD Billing &amp; Incentive Report</h3>
                    <p style="font-size: 13px; color: var(--muted); margin-top: 2px;">
                        Filter nursing billing records and generate SAP HR incentive report.
                    </p>
                </div>
            </div>
            <span style="font-size: 12px; font-weight: 600; background: #eff6ff; color: #2563eb; padding: 4px 12px; border-radius: 20px;">
                Wage Type: 5107
            </span>
        </div>

        <form id="dashNursingForm" method="GET" action="nursing_report.php" style="display: grid; grid-template-columns: 1fr 1fr auto auto auto; gap: 14px; align-items: flex-end;">
            <div>
                <label style="display: block; font-size: 12.5px; font-weight: 600; color: var(--text); margin-bottom: 6px;">From Date</label>
                <input type="date" id="dash_from_date" name="from_date" value="2026-01-01" required style="width: 100%; height: 40px; padding: 0 12px; border: 1px solid var(--border); border-radius: 8px; font-size: 13.5px; font-family: inherit; background: #f8fafc; outline: none;">
            </div>
            <div>
                <label style="display: block; font-size: 12.5px; font-weight: 600; color: var(--text); margin-bottom: 6px;">To Date</label>
                <input type="date" id="dash_to_date" name="to_date" value="2026-09-30" required style="width: 100%; height: 40px; padding: 0 12px; border: 1px solid var(--border); border-radius: 8px; font-size: 13.5px; font-family: inherit; background: #f8fafc; outline: none;">
            </div>
            <button type="submit" style="height: 40px; padding: 0 20px; background: var(--primary); color: #fff; border: none; border-radius: 8px; font-size: 13.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: background .2s;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
                View Report
            </button>
            <button type="submit" formaction="export_nursing_excel.php" style="height: 40px; padding: 0 18px; background: #107c41; color: #fff; border: none; border-radius: 8px; font-size: 13.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: background .2s;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Export Excel
            </button>
            <button type="button" onclick="openDashNursingEmailModal()" style="height: 40px; padding: 0 18px; background: #4f46e5; color: #fff; border: none; border-radius: 8px; font-size: 13.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: background .2s;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                    <polyline points="22,6 12,13 2,6"></polyline>
                </svg>
                Email Excel
            </button>
        </form>
    </div>

    <!-- Quick Actions Banner -->
    <div style="background: var(--white); border-radius: 14px; padding: 20px 24px; box-shadow: var(--card-shadow); border: 1px solid var(--border); margin-bottom: 28px; display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 48px; height: 48px; border-radius: 12px; background: #ecfdf5; display: flex; align-items: center; justify-content: center; font-size: 24px; flex-shrink: 0;">
                📊
            </div>
            <div>
                <h3 style="font-size: 16px; font-weight: 700; color: var(--text);">Employee Period Reports &amp; Excel Export</h3>
                <p style="font-size: 13px; color: var(--muted); margin-top: 2px;">Filter and export employee period reports to Excel.</p>
            </div>
        </div>
        <div style="display: flex; gap: 10px;">
            <a href="employee_report.php" style="height: 38px; padding: 0 18px; background: #107c41; color: #fff; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="16" y1="13" x2="8" y2="13"></line>
                    <line x1="16" y1="17" x2="8" y2="17"></line>
                </svg>
                Open Excel Reports
            </a>
            <a href="employee_verify.php" style="height: 38px; padding: 0 16px; background: var(--bg); color: var(--text); border: 1px solid var(--border); border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
                Register Employee
            </a>
        </div>
    </div>

    <!-- Bottom grid -->
    <div class="bottom-grid">

        <div class="info-card">
            <div class="card-head"><div class="dot"></div> Session Information</div>
            <div class="info-row"><span class="info-label">Username</span><span class="info-val"><?= $username ?></span></div>
            <div class="info-row"><span class="info-label">Status</span><span class="info-val"><span class="badge-pill">Authenticated</span></span></div>
            <div class="info-row"><span class="info-label">Signed in at</span><span class="info-val"><?= $loginTime ?></span></div>
            <div class="info-row"><span class="info-label">Session Timeout</span><span class="info-val">30 minutes</span></div>
            <div class="info-row"><span class="info-label">Host</span><span class="info-val">localhost:1521</span></div>
            <div class="info-row"><span class="info-label">Service Name</span><span class="info-val">orcl</span></div>
        </div>

        <div class="session-card">
            <div class="card-head"><div class="dot"></div> Session Countdown</div>
            <div class="countdown-wrap">
                <div class="countdown-ring">
                    <svg viewBox="0 0 100 100" width="100" height="100">
                        <circle class="bg" cx="50" cy="50" r="45"/>
                        <circle class="bar" id="ring-bar" cx="50" cy="50" r="45"/>
                    </svg>
                    <div class="ring-label">
                        <div class="ring-time" id="ring-time">30:00</div>
                        <div class="ring-sub">remaining</div>
                    </div>
                </div>
                <div class="session-meta">
                    <span>Timeout after <strong>30 min</strong> of inactivity.</span>
                    <span>Activity resets on each page load.</span>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
    const loginTs  = <?= $_SESSION['login_time'] ?> * 1000;
    const timeout  = <?= SESSION_TIMEOUT ?> * 1000;
    const totalSec = <?= SESSION_TIMEOUT ?>;
    const CIRC     = 2 * Math.PI * 45; // ≈ 283

    function pad(n) { return String(n).padStart(2,'0'); }

    function tick() {
        const now     = Date.now();
        const leftMs  = Math.max(0, timeout - (now - loginTs));
        const leftSec = Math.floor(leftMs / 1000);
        const elapsedSec = Math.floor((now - loginTs) / 1000);

        // Countdown timer
        const m = Math.floor(leftSec / 60), s = leftSec % 60;
        document.getElementById('ring-time').textContent = pad(m) + ':' + pad(s);

        // Ring
        const pct = leftSec / totalSec;
        document.getElementById('ring-bar').style.strokeDashoffset = CIRC * (1 - pct);
        document.getElementById('ring-bar').style.stroke = pct > .3 ? '#4f6ef7' : pct > .1 ? '#f59e0b' : '#ef4444';

        // Remaining badge
        document.getElementById('remaining-min').textContent = m + 'm';

        // Elapsed
        const em = Math.floor(elapsedSec / 60), es = elapsedSec % 60;
        document.getElementById('elapsed-display').textContent = em + ':' + pad(es);

        if (leftSec === 0) window.location.href = 'login.php?error=session_expired';
    }

    document.getElementById('ring-bar').style.strokeDasharray = CIRC;
    tick();
    setInterval(tick, 1000);
</script>

<!-- Email Report Modal Component -->
<?php require_once 'email_modal.inc.php'; ?>
<script>
function openDashNursingEmailModal() {
    const fromVal = document.getElementById('dash_from_date') ? document.getElementById('dash_from_date').value : '2026-01-01';
    const toVal   = document.getElementById('dash_to_date') ? document.getElementById('dash_to_date').value : '2026-09-30';

    openEmailModal({
        reportType: 'nursing',
        reportTitle: 'Nursing IPD Billing & Incentive Report',
        fromDate: fromVal,
        toDate: toVal
    });
}
</script>

</body>
</html>
