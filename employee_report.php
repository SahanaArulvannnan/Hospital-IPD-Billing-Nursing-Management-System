<?php
/**
 * employee_report.php
 * Comprehensive Employee Records & Date-Range Filter Report.
 * Displays matching employee records and enables 1-click Excel (.xls) and CSV export.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors',     '1');

session_start();
require_once 'config.php';
date_default_timezone_set('Asia/Kolkata');

/* ── Session Guard ── */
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
$initials = strtoupper(substr($username, 0, 2));

/* ── Collect Filters ── */
// Default: Current month start to today if no date provided
$default_from = date('Y-m-01');
$default_to   = date('Y-m-d');

$has_filtered = isset($_GET['filter_submitted']);
$from_date    = trim($_GET['from_date'] ?? ($has_filtered ? '' : $default_from));
$to_date      = trim($_GET['to_date']   ?? ($has_filtered ? '' : $default_to));
$department   = trim($_GET['department'] ?? 'all');

// Validate dates
if ($from_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from_date)) {
    $from_date = '';
}
if ($to_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to_date)) {
    $to_date = '';
}

// Swap if reversed
if ($from_date !== '' && $to_date !== '' && $from_date > $to_date) {
    $tmp = $from_date;
    $from_date = $to_date;
    $to_date = $tmp;
}

// Filter period is strictly based on Date of Joining
$date_col   = 'DATE_OF_JOINING';
$date_label = 'Date of Joining (DOJ)';

/* ── Department List ── */
$departments = [
    'Engineering', 'Information Technology', 'Human Resources',
    'Finance & Accounts', 'Sales & Marketing', 'Operations',
    'Product Management', 'Design', 'Data & Analytics',
    'Legal & Compliance', 'Administration',
];

/* ── Query Records ── */
$employees = [];
$db_error = null;

$conn = @oci_connect(DB_USERNAME, DB_PASSWORD, DB_TNS);
if (!$conn) {
    $e = oci_error();
    $db_error = 'Database connection error: ' . ($e['message'] ?? 'Could not connect to Oracle.');
} else {
    // Auto-create EMPLOYEES table if it does not exist yet
    $createSql = "
        BEGIN
            EXECUTE IMMEDIATE '
                CREATE TABLE EMPLOYEES (
                    EMP_ID            VARCHAR2(20)   PRIMARY KEY,
                    FULL_NAME         VARCHAR2(100)  NOT NULL,
                    AGE               NUMBER(3),
                    DATE_OF_BIRTH     DATE,
                    GENDER            VARCHAR2(10),
                    DESIGNATION       VARCHAR2(100),
                    DEPARTMENT        VARCHAR2(100),
                    DATE_OF_JOINING   DATE,
                    EMP_TYPE          VARCHAR2(20),
                    WORK_LOCATION     VARCHAR2(100),
                    SALARY            NUMBER(12,2),
                    EMAIL             VARCHAR2(150),
                    PHONE             VARCHAR2(20),
                    ADDRESS           VARCHAR2(300),
                    EMERGENCY_CONTACT VARCHAR2(100),
                    EMERGENCY_PHONE   VARCHAR2(20),
                    VERIFIED_BY       VARCHAR2(100),
                    CREATED_AT        DATE DEFAULT SYSDATE
                )
            ';
        EXCEPTION WHEN OTHERS THEN
            IF SQLCODE != -955 THEN RAISE; END IF;
        END;
    ";
    $initStmt = oci_parse($conn, $createSql);
    if ($initStmt) { @oci_execute($initStmt); oci_free_statement($initStmt); }

    $sql = "
        SELECT
            EMP_ID,
            FULL_NAME,
            AGE,
            TO_CHAR(DATE_OF_BIRTH, 'YYYY-MM-DD') AS DOB,
            GENDER,
            DESIGNATION,
            DEPARTMENT,
            TO_CHAR(DATE_OF_JOINING, 'YYYY-MM-DD') AS DATE_OF_JOINING,
            EMP_TYPE,
            WORK_LOCATION,
            SALARY,
            EMAIL,
            PHONE,
            ADDRESS,
            EMERGENCY_CONTACT,
            EMERGENCY_PHONE,
            VERIFIED_BY,
            TO_CHAR(CREATED_AT, 'YYYY-MM-DD HH24:MI:SS') AS CREATED_AT
        FROM EMPLOYEES
        WHERE 1=1
    ";

    if ($from_date !== '') {
        $sql .= " AND TRUNC($date_col) >= TO_DATE(:from_date, 'YYYY-MM-DD')";
    }
    if ($to_date !== '') {
        $sql .= " AND TRUNC($date_col) <= TO_DATE(:to_date, 'YYYY-MM-DD')";
    }
    if ($department !== '' && strtolower($department) !== 'all') {
        $sql .= " AND DEPARTMENT = :dept";
    }

    $sql .= " ORDER BY $date_col DESC, EMP_ID ASC";

    $stmt = oci_parse($conn, $sql);
    if ($stmt) {
        if ($from_date !== '') {
            oci_bind_by_name($stmt, ':from_date', $from_date);
        }
        if ($to_date !== '') {
            oci_bind_by_name($stmt, ':to_date', $to_date);
        }
        if ($department !== '' && strtolower($department) !== 'all') {
            oci_bind_by_name($stmt, ':dept', $department);
        }

        $exec = @oci_execute($stmt);
        if ($exec) {
            while ($row = oci_fetch_assoc($stmt)) {
                $employees[] = $row;
            }
        } else {
            $e = oci_error($stmt);
            $db_error = 'Failed to execute query: ' . ($e['message'] ?? '');
        }
        oci_free_statement($stmt);
    } else {
        $e = oci_error($conn);
        $db_error = 'Failed to prepare query: ' . ($e['message'] ?? '');
    }
    oci_close($conn);
}

// Compute summary stats
$total_count  = count($employees);
$total_salary = 0.0;
$salary_count = 0;
$dept_counts  = [];

foreach ($employees as $emp) {
    if ($emp['SALARY'] !== null && $emp['SALARY'] !== '') {
        $total_salary += (float)$emp['SALARY'];
        $salary_count++;
    }
    $d = $emp['DEPARTMENT'] ?: 'Unassigned';
    $dept_counts[$d] = ($dept_counts[$d] ?? 0) + 1;
}
$avg_salary = $salary_count > 0 ? ($total_salary / $salary_count) : 0;

// Export URL builder
$export_query = http_build_query([
    'from_date'  => $from_date,
    'to_date'    => $to_date,
    'department' => $department,
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Period Report &amp; Excel Export — Oracle Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary:       #4f6ef7;
            --primary-dark:  #3b55d4;
            --primary-glow:  rgba(79,110,247,.18);
            --excel-green:   #107c41;
            --excel-green-dark: #0b5c30;
            --excel-glow:    rgba(16,124,65,.2);
            --danger:        #ef4444;
            --danger-bg:     #fef2f2;
            --success:       #10b981;
            --success-bg:    #ecfdf5;
            --text-main:     #0f172a;
            --text-muted:    #64748b;
            --border:        #e2e8f0;
            --bg-input:      #f8fafc;
            --bg-page:       #f1f5f9;
            --white:         #ffffff;
            --card-shadow:   0 4px 24px rgba(0,0,0,.08);
            --nav-bg:        linear-gradient(135deg, #0d1b4b, #0a0f2e);
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', system-ui, sans-serif; background: var(--bg-page); min-height: 100vh; color: var(--text-main); }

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
            font-size: 16px;
        }
        .nav-brand span { font-size: 16px; font-weight: 700; color: #fff; letter-spacing: .2px; }
        .nav-right { display: flex; align-items: center; gap: 12px; }
        .nav-avatar {
            width: 34px; height: 34px;
            background: linear-gradient(135deg,#4f6ef7,#a78bfa);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 13px; font-weight: 700; color: #fff; letter-spacing: .5px;
        }
        .nav-name { font-size: 13.5px; font-weight: 500; color: rgba(255,255,255,.8); }
        .btn-nav {
            height: 32px; padding: 0 14px;
            background: rgba(255,255,255,.1);
            border: 1px solid rgba(255,255,255,.2);
            border-radius: 7px;
            color: #fff; font-size: 13px; font-weight: 500; font-family: inherit;
            cursor: pointer; text-decoration: none; display: flex; align-items: center; gap: 6px;
            transition: background .2s, border-color .2s;
        }
        .btn-nav:hover { background: rgba(255,255,255,.2); }
        .btn-nav.active { background: rgba(79,110,247,.35); border-color: rgba(79,110,247,.6); }

        /* ── Page Layout ── */
        .page-wrap { max-width: 1240px; margin: 0 auto; padding: 32px 24px 60px; }

        /* ── Page Header ── */
        .page-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            border-radius: 16px;
            padding: 28px 36px;
            margin-bottom: 24px;
            display: flex; align-items: center; justify-content: space-between;
            box-shadow: 0 8px 28px rgba(30,58,138,.3);
            position: relative; overflow: hidden;
        }
        .page-header::before {
            content: '';
            position: absolute; right: -50px; top: -50px;
            width: 180px; height: 180px;
            background: rgba(255,255,255,.08);
            border-radius: 50%;
        }
        .ph-text h1 { font-size: 22px; font-weight: 700; color: #fff; margin-bottom: 5px; }
        .ph-text p  { font-size: 13.5px; color: rgba(255,255,255,.8); }
        .ph-icon { font-size: 44px; opacity: .95; position: relative; z-index: 1; }

        /* ── Filter Card ── */
        .card {
            background: var(--white);
            border-radius: 16px;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border);
            margin-bottom: 24px;
            overflow: hidden;
        }
        .card-header {
            padding: 16px 24px;
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; justify-content: space-between;
            background: #fafbff;
        }
        .card-header h2 {
            font-size: 15px; font-weight: 700; color: var(--text-main);
            display: flex; align-items: center; gap: 8px;
        }
        .card-header .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--primary); }

        .filter-body { padding: 20px 24px; }

        /* Presets Bar */
        .preset-bar {
            display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
            margin-bottom: 18px; padding-bottom: 16px;
            border-bottom: 1px solid #f1f5f9;
        }
        .preset-title { font-size: 12px; font-weight: 600; color: var(--text-muted); margin-right: 4px; text-transform: uppercase; letter-spacing: .5px; }
        .btn-preset {
            padding: 5px 12px;
            background: var(--bg-input);
            border: 1px solid var(--border);
            border-radius: 20px;
            font-size: 12px; font-weight: 500; color: var(--text-main);
            cursor: pointer; transition: all .2s;
        }
        .btn-preset:hover {
            background: #eff6ff; border-color: var(--primary); color: var(--primary);
        }

        /* Filter Grid */
        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            align-items: end;
        }
        .field { display: flex; flex-direction: column; gap: 6px; }
        .field label { font-size: 12.5px; font-weight: 600; color: var(--text-main); }
        .field-input {
            width: 100%; height: 42px;
            padding: 0 12px;
            border: 1.5px solid var(--border);
            border-radius: 9px;
            font-size: 13.5px; font-family: inherit;
            color: var(--text-main); background: var(--bg-input);
            outline: none; transition: border-color .2s, box-shadow .2s;
        }
        .field-input:focus {
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 3px var(--primary-glow);
        }
        select.field-input { cursor: pointer; }

        /* Actions */
        .filter-actions {
            display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
            margin-top: 18px; padding-top: 16px;
            border-top: 1px solid #f1f5f9;
        }
        .btn {
            height: 42px; padding: 0 18px;
            border-radius: 9px;
            font-size: 13.5px; font-weight: 600; font-family: inherit;
            cursor: pointer; text-decoration: none;
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            transition: all .2s;
            border: none;
        }
        .btn-primary {
            background: var(--primary); color: #fff;
            box-shadow: 0 2px 8px rgba(79,110,247,.3);
        }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-excel {
            background: var(--excel-green); color: #fff;
            box-shadow: 0 2px 8px rgba(16,124,65,.3);
        }
        .btn-excel:hover { background: var(--excel-green-dark); box-shadow: 0 4px 12px rgba(16,124,65,.4); }
        .btn-outline {
            background: #fff; color: var(--text-main);
            border: 1.5px solid var(--border);
        }
        .btn-outline:hover { background: var(--bg-input); border-color: #cbd5e1; }

        /* ── Metric Stats ── */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: #fff;
            border-radius: 14px;
            padding: 18px 20px;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border);
            display: flex; align-items: center; gap: 14px;
        }
        .stat-icon {
            width: 44px; height: 44px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 20px; flex-shrink: 0;
        }
        .icon-blue   { background: #eff6ff; color: #2563eb; }
        .icon-green  { background: #ecfdf5; color: #059669; }
        .icon-purple { background: #faf5ff; color: #7c3aed; }
        .icon-amber  { background: #fffbeb; color: #d97706; }
        .stat-val { font-size: 20px; font-weight: 700; color: var(--text-main); }
        .stat-label { font-size: 11.5px; font-weight: 500; color: var(--text-muted); margin-top: 2px; }

        /* ── Results Table ── */
        .table-toolbar {
            padding: 16px 24px;
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; justify-content: space-between;
            gap: 16px; flex-wrap: wrap;
        }
        .search-box {
            position: relative; max-width: 280px; width: 100%;
        }
        .search-box input {
            width: 100%; height: 36px;
            padding: 0 12px 0 34px;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            font-size: 13px; font-family: inherit;
            outline: none;
        }
        .search-box input:focus { border-color: var(--primary); }
        .search-icon {
            position: absolute; left: 10px; top: 50%; transform: translateY(-50%);
            color: #94a3b8; pointer-events: none;
        }

        .table-wrap { overflow-x: auto; max-height: 600px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; }
        thead { background: #f8fafc; position: sticky; top: 0; z-index: 10; }
        th {
            padding: 12px 16px;
            font-size: 11.5px; font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase; letter-spacing: .5px;
            border-bottom: 1.5px solid var(--border);
            white-space: nowrap;
        }
        td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
            color: var(--text-main);
            vertical-align: middle;
            white-space: nowrap;
        }
        tr:hover td { background: #fafbff; }

        .emp-id-badge {
            font-family: 'Courier New', monospace;
            font-size: 12px;
            background: rgba(79,110,247,.08);
            color: var(--primary);
            border-radius: 6px;
            padding: 3px 8px;
            font-weight: 700;
            display: inline-block;
        }
        .emp-name { font-weight: 600; color: var(--text-main); }
        .emp-sub { font-size: 11px; color: var(--text-muted); margin-top: 2px; }
        .pill {
            display: inline-flex; align-items: center; gap: 4px;
            padding: 3px 9px; border-radius: 20px;
            font-size: 11.5px; font-weight: 600;
        }
        .pill-blue   { background: #eff6ff; color: #1d4ed8; }
        .pill-green  { background: #dcfce7; color: #15803d; }
        .pill-purple { background: #f3e8ff; color: #6b21a8; }
        .pill-gray   { background: #f1f5f9; color: #475569; }

        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: var(--text-muted);
        }
        .empty-state svg { margin-bottom: 12px; opacity: .4; }
        .empty-state h3 { font-size: 16px; font-weight: 600; color: var(--text-main); margin-bottom: 6px; }
        .empty-state p { font-size: 13.5px; }

        /* Error alert */
        .alert-error {
            padding: 14px 18px;
            background: var(--danger-bg);
            border: 1px solid #fecaca;
            border-radius: 12px;
            color: #b91c1c;
            font-size: 13.5px;
            margin-bottom: 20px;
        }

        @media (max-width: 900px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .nav { padding: 0 16px; }
            .nav-name { display: none; }
        }
        @media (max-width: 600px) {
            .stats-grid { grid-template-columns: 1fr; }
            .page-header { flex-direction: column; text-align: center; gap: 12px; }
        }
    </style>
</head>
<body>

<!-- ── Navbar ── -->
<nav class="nav">
    <div class="nav-brand">
        <div class="nav-logo">🗄️</div>
        <span>Oracle Portal</span>
    </div>
    <div class="nav-right">
        <div class="nav-avatar"><?= $initials ?></div>
        <span class="nav-name"><?= $username ?></span>
        <a href="dashboard.php" class="btn-nav">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>
            </svg>
            Dashboard
        </a>
        <a href="employee_verify.php" class="btn-nav">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 3H8a1 1 0 0 0-1 1v3h10V4a1 1 0 0 0-1-1z"/>
            </svg>
            Register Employee
        </a>
        <a href="nursing_report.php" class="btn-nav" style="background: rgba(79,110,247,0.3); border-color: rgba(79,110,247,0.5); color: #93c5fd;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="12" y1="18" x2="12" y2="12"></line>
                <line x1="9" y1="15" x2="15" y2="15"></line>
            </svg>
            Nursing Report
        </a>
        <a href="employee_report.php" class="btn-nav active">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
            </svg>
            Excel Reports
        </a>
        <a href="dashboard.php?logout=1" class="btn-nav">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            Sign Out
        </a>
    </div>
</nav>

<div class="page-wrap">

    <!-- ── Header Banner ── -->
    <div class="page-header">
        <div class="ph-text">
            <h1>Employee Period Report &amp; Excel Export</h1>
            <p>Filter employees by Date of Joining (From &amp; To Date range) and download complete records directly as an Excel spreadsheet (.xls) or CSV.</p>
        </div>
        <div class="ph-icon">📊</div>
    </div>

    <?php if ($db_error): ?>
    <div class="alert-error">
        <strong>Database Notice:</strong> <?= htmlspecialchars($db_error, ENT_QUOTES, 'UTF-8') ?>
    </div>
    <?php endif; ?>

    <!-- ── Filter Card ── -->
    <div class="card">
        <div class="card-header">
            <h2><div class="dot"></div> Date Range Filter (Date of Joining) &amp; Export Controls</h2>
            <span style="font-size: 12.5px; color: var(--text-muted);">
                Filtering by <strong>Date of Joining (DOJ)</strong>
            </span>
        </div>
        <div class="filter-body">

            <!-- Quick Presets -->
            <div class="preset-bar">
                <span class="preset-title">Quick Ranges:</span>
                <button type="button" class="btn-preset" onclick="setRange('this_month')">This Month</button>
                <button type="button" class="btn-preset" onclick="setRange('last_month')">Last Month</button>
                <button type="button" class="btn-preset" onclick="setRange('last_30_days')">Last 30 Days</button>
                <button type="button" class="btn-preset" onclick="setRange('this_year')">This Year</button>
                <button type="button" class="btn-preset" onclick="setRange('all_time')">All Time</button>
            </div>

            <form method="GET" action="employee_report.php" id="filter-form">
                <input type="hidden" name="filter_submitted" value="1">

                <div class="filter-grid">
                    <!-- From Date (DOJ) -->
                    <div class="field">
                        <label for="from_date">From Date (DOJ)</label>
                        <input type="date" id="from_date" name="from_date" class="field-input"
                               value="<?= htmlspecialchars($from_date, ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <!-- To Date (DOJ) -->
                    <div class="field">
                        <label for="to_date">To Date (DOJ)</label>
                        <input type="date" id="to_date" name="to_date" class="field-input"
                               value="<?= htmlspecialchars($to_date, ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <!-- Department -->
                    <div class="field">
                        <label for="department">Department</label>
                        <select id="department" name="department" class="field-input">
                            <option value="all">All Departments</option>
                            <?php foreach ($departments as $d): ?>
                            <option value="<?= htmlspecialchars($d, ENT_QUOTES, 'UTF-8') ?>" <?= ($department === $d) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($d, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        Filter Records
                    </button>

                    <!-- Export Excel (.xls) -->
                    <a href="export_excel.php?format=xls&<?= $export_query ?>" class="btn btn-excel" id="btn-export-excel" title="Download formatted Microsoft Excel (.xls) file">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <line x1="12" y1="18" x2="12" y2="12"></line>
                            <line x1="9" y1="15" x2="12" y2="18"></line>
                            <line x1="15" y1="15" x2="12" y2="18"></line>
                        </svg>
                        Export to Excel (.xls)
                    </a>

                    <!-- Export CSV -->
                    <a href="export_excel.php?format=csv&<?= $export_query ?>" class="btn btn-outline" id="btn-export-csv" title="Download standard CSV file">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        Export CSV
                    </a>

                    <!-- Send as Email -->
                    <button type="button" class="btn btn-mail" id="btn-email-report" onclick="triggerEmployeeEmailModal()" title="Send generated Excel report via email">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                            <polyline points="22,6 12,13 2,6"></polyline>
                        </svg>
                        Send as Email
                    </button>

                    <a href="employee_report.php" class="btn btn-outline" style="margin-left: auto;">
                        Reset
                    </a>
                </div>
            </form>

        </div>
    </div>

    <!-- ── Summary Stats ── -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon icon-blue">👥</div>
            <div>
                <div class="stat-val"><?= $total_count ?></div>
                <div class="stat-label">Matching Employees</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon icon-green">📅</div>
            <div>
                <div class="stat-val" style="font-size: 15px; font-weight: 600;">
                    <?= ($from_date && $to_date) ? "{$from_date} — {$to_date}" : (($from_date) ? "From {$from_date}" : (($to_date) ? "Up to {$to_date}" : "All Time")) ?>
                </div>
                <div class="stat-label">Filtered Date of Joining (DOJ)</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon icon-purple">🏢</div>
            <div>
                <div class="stat-val"><?= count($dept_counts) ?></div>
                <div class="stat-label">Departments Covered</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon icon-amber">💰</div>
            <div>
                <div class="stat-val" style="font-size: 17px;">
                    <?= $avg_salary > 0 ? ('₹' . number_format($avg_salary, 0)) : '—' ?>
                </div>
                <div class="stat-label">Avg. Salary / Month</div>
            </div>
        </div>
    </div>

    <!-- ── Records Table ── -->
    <div class="card">
        <div class="table-toolbar">
            <div style="display:flex; align-items:center; gap:10px;">
                <h3 style="font-size:15px; font-weight:700;">Employee Records</h3>
                <span id="record-count-badge" style="font-size:12px; font-weight:600; padding:2px 8px; border-radius:12px; background:#eff6ff; color:var(--primary); transition:all .2s;">
                    <?= $total_count ?> found
                </span>
            </div>

            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <!-- Column scope selector -->
                <select id="search-scope" onchange="filterTable()" title="Filter by specific column" style="height:36px; padding:0 10px; border:1.5px solid var(--border); border-radius:8px; font-size:12.5px; font-family:inherit; background:var(--bg-input); color:var(--text-main); cursor:pointer;">
                    <option value="all">All Employee Details</option>
                    <option value="name">Name Only</option>
                    <option value="id">Employee ID</option>
                    <option value="role">Designation</option>
                    <option value="dept">Department</option>
                    <option value="contact">Contact (Email/Phone)</option>
                </select>

                <!-- Search input box with clear button -->
                <div class="search-box" style="position:relative; width:260px;">
                    <svg class="search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="table-search" placeholder="Quick search in table..."
                           value=""
                           oninput="filterTable()" onkeydown="if(event.key==='Escape') clearSearch()">
                    <button type="button" id="search-clear-btn" onclick="clearSearch()" aria-label="Clear search"
                            style="display:none; position:absolute; right:10px; top:50%; transform:translateY(-50%); background:none; border:none; color:#94a3b8; font-size:14px; cursor:pointer; line-height:1; padding:2px;">✕</button>
                </div>

                <a href="export_excel.php?format=xls&<?= $export_query ?>" class="btn btn-excel" id="toolbar-download-excel" style="height:36px; padding:0 14px; font-size:12.5px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="12" y1="18" x2="12" y2="12"></line>
                        <line x1="9" y1="15" x2="12" y2="18"></line>
                        <line x1="15" y1="15" x2="12" y2="18"></line>
                    </svg>
                    Download Excel
                </a>

                <button type="button" class="btn btn-mail" onclick="triggerEmployeeEmailModal()" style="height:36px; padding:0 14px; font-size:12.5px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                        <polyline points="22,6 12,13 2,6"></polyline>
                    </svg>
                    Email Report
                </button>
            </div>
        </div>

        <div class="table-wrap">
            <table id="emp-data-table">
                <thead>
                    <tr>
                        <th style="width:40px; text-align:center;">#</th>
                        <th>Employee ID</th>
                        <th>Full Name</th>
                        <th>Designation</th>
                        <th>Department</th>
                        <th>Date of Joining</th>
                        <th>Type</th>
                        <th>Work Location</th>
                        <th>Salary</th>
                        <th>Contact</th>
                        <th>Verified By</th>
                        <th>Created At</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($employees)): ?>
                    <tr>
                        <td colspan="12">
                            <div class="empty-state">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
                                    <line x1="23" y1="11" x2="17" y2="11"/>
                                </svg>
                                <h3>No Employees Found in this Date Range</h3>
                                <p>Try adjusting your "From Date" and "To Date" or selecting "All Time" above.</p>
                            </div>
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php $i = 1; foreach ($employees as $row): ?>
                        <tr class="emp-data-row">
                            <td style="text-align:center; color:var(--text-muted); font-size:12px;"><?= $i++ ?></td>
                            <td><span class="emp-id-badge"><?= htmlspecialchars($row['EMP_ID'] ?? '', ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td>
                                <div class="emp-name"><?= htmlspecialchars($row['FULL_NAME'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="emp-sub"><?= htmlspecialchars($row['GENDER'] ?? '', ENT_QUOTES, 'UTF-8') ?> &bull; Age <?= htmlspecialchars((string)($row['AGE'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td><?= htmlspecialchars($row['DESIGNATION'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="pill pill-blue"><?= htmlspecialchars($row['DEPARTMENT'] ?? 'General', ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td><strong><?= htmlspecialchars($row['DATE_OF_JOINING'] ?? '—', ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><span class="pill pill-purple"><?= htmlspecialchars($row['EMP_TYPE'] ?? 'Full-Time', ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td><?= htmlspecialchars($row['WORK_LOCATION'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= ($row['SALARY'] !== null && $row['SALARY'] !== '') ? ('₹' . number_format((float)$row['SALARY'], 2)) : '—' ?></td>
                            <td>
                                <div><a href="mailto:<?= htmlspecialchars($row['EMAIL'] ?? '', ENT_QUOTES, 'UTF-8') ?>" style="color:var(--primary); text-decoration:none;"><?= htmlspecialchars($row['EMAIL'] ?? '', ENT_QUOTES, 'UTF-8') ?></a></div>
                                <div class="emp-sub"><?= htmlspecialchars($row['PHONE'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td><?= htmlspecialchars($row['VERIFIED_BY'] ?: 'System', ENT_QUOTES, 'UTF-8') ?></td>
                            <td style="font-size:12px; color:var(--text-muted);"><?= htmlspecialchars($row['CREATED_AT'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <!-- Client-side No Search Results Row -->
                        <tr id="no-search-results-row" style="display:none;">
                            <td colspan="12" style="text-align:center; padding:45px 20px; color:var(--text-muted);">
                                <div style="font-size:28px; margin-bottom:8px;">🔍</div>
                                <div style="font-size:15px; font-weight:600; color:var(--text-main); margin-bottom:4px;">No matching employees found</div>
                                <p style="font-size:13px; margin-bottom:12px;">No records match "<strong id="no-search-query" style="color:var(--text-main);"></strong>" in the selected criteria.</p>
                                <button type="button" class="btn btn-outline" onclick="clearSearch()" style="height:32px; padding:0 14px; font-size:12px; display:inline-flex;">Clear Search</button>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
/* ── Quick Date Range Preset Selector ── */
function formatDate(d) {
    const year  = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day   = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function setRange(range) {
    const fromInput = document.getElementById('from_date');
    const toInput   = document.getElementById('to_date');
    const today     = new Date();

    if (range === 'this_month') {
        const start = new Date(today.getFullYear(), today.getMonth(), 1);
        fromInput.value = formatDate(start);
        toInput.value   = formatDate(today);
    } else if (range === 'last_month') {
        const start = new Date(today.getFullYear(), today.getMonth() - 1, 1);
        const end   = new Date(today.getFullYear(), today.getMonth(), 0);
        fromInput.value = formatDate(start);
        toInput.value   = formatDate(end);
    } else if (range === 'last_30_days') {
        const past = new Date();
        past.setDate(today.getDate() - 30);
        fromInput.value = formatDate(past);
        toInput.value   = formatDate(today);
    } else if (range === 'this_year') {
        const start = new Date(today.getFullYear(), 0, 1);
        fromInput.value = formatDate(start);
        toInput.value   = formatDate(today);
    } else if (range === 'all_time') {
        fromInput.value = '';
        toInput.value   = '';
    }

    // Automatically trigger form submit
    document.getElementById('filter-form').submit();
}

/* ── Live Client-side Table Search ── */
function filterTable() {
    const input = document.getElementById('table-search');
    if (!input) return;
    const filter = input.value.trim().toLowerCase();
    const scopeEl = document.getElementById('search-scope');
    const scope = scopeEl ? scopeEl.value : 'all';

    const clearBtn = document.getElementById('search-clear-btn');
    if (clearBtn) {
        clearBtn.style.display = filter.length > 0 ? 'inline-flex' : 'none';
    }

    const rows = document.querySelectorAll('#emp-data-table tbody tr.emp-data-row');
    const tokens = filter.split(/\s+/).filter(Boolean);
    let visibleCount = 0;

    rows.forEach(tr => {
        const cells = tr.getElementsByTagName('td');
        if (!cells || cells.length === 0) return;

        if (tokens.length === 0) {
            tr.style.display = '';
            visibleCount++;
            return;
        }

        let targetText = '';
        if (scope === 'name') {
            targetText = cells[2] ? cells[2].innerText : '';
        } else if (scope === 'id') {
            targetText = cells[1] ? cells[1].innerText : '';
        } else if (scope === 'role') {
            targetText = cells[3] ? cells[3].innerText : '';
        } else if (scope === 'dept') {
            targetText = cells[4] ? cells[4].innerText : '';
        } else if (scope === 'contact') {
            targetText = cells[9] ? cells[9].innerText : '';
        } else {
            // Default 'all': Employee Details (cols 1 through 9: ID, Name, Role, Dept, DOJ, Type, Location, Salary, Contact)
            targetText = [1, 2, 3, 4, 5, 6, 7, 8, 9]
                .map(idx => (cells[idx] ? cells[idx].innerText : ''))
                .join(' ');
        }

        targetText = targetText.toLowerCase();

        // Check if all tokens match
        const isMatch = tokens.every(token => targetText.indexOf(token) > -1);

        if (isMatch) {
            tr.style.display = '';
            visibleCount++;
        } else {
            tr.style.display = 'none';
        }
    });

    // Update count badge
    const badge = document.getElementById('record-count-badge');
    if (badge) {
        if (tokens.length === 0) {
            badge.textContent = rows.length + ' found';
            badge.style.background = '#eff6ff';
            badge.style.color = 'var(--primary)';
        } else {
            badge.textContent = visibleCount + ' of ' + rows.length + ' found';
            badge.style.background = visibleCount > 0 ? '#dcfce7' : '#fee2e2';
            badge.style.color = visibleCount > 0 ? '#15803d' : '#b91c1c';
        }
    }

    // Toggle No-results row
    const noResultsRow = document.getElementById('no-search-results-row');
    if (noResultsRow) {
        if (rows.length > 0 && visibleCount === 0 && tokens.length > 0) {
            noResultsRow.style.display = '';
            const querySpan = document.getElementById('no-search-query');
            if (querySpan) querySpan.textContent = input.value.trim();
        } else {
            noResultsRow.style.display = 'none';
        }
    }

    // Dynamically sync filter with the toolbar "Download Excel" button
    const excelBtn = document.getElementById('toolbar-download-excel');
    if (excelBtn) {
        try {
            const url = new URL(excelBtn.href, window.location.origin);
            if (filter) {
                url.searchParams.set('search', filter);
            } else {
                url.searchParams.delete('search');
            }
            excelBtn.href = url.pathname + url.search;
        } catch(e) {}
    }
}

function clearSearch() {
    const input = document.getElementById('table-search');
    if (input) {
        input.value = '';
        filterTable();
        input.focus();
    }
}

// Ensure filterTable runs once on load if search has pre-filled value
document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('table-search');
    if (input && input.value.trim() !== '') {
        filterTable();
    }
});
</script>

<!-- Email Report Modal Component -->
<?php require_once 'email_modal.inc.php'; ?>
<script>
function triggerEmployeeEmailModal() {
    const fromVal   = document.getElementById('from_date') ? document.getElementById('from_date').value : '<?= $from_date ?>';
    const toVal     = document.getElementById('to_date') ? document.getElementById('to_date').value : '<?= $to_date ?>';
    const deptVal   = document.getElementById('department') ? document.getElementById('department').value : '<?= $department ?>';
    const searchVal = document.getElementById('table-search') ? document.getElementById('table-search').value : '';

    openEmailModal({
        reportType: 'employee',
        reportTitle: 'Employee Records Report',
        fromDate: fromVal,
        toDate: toVal,
        department: deptVal,
        search: searchVal,
        recordCount: <?= (int)$total_count ?>
    });
}
</script>

</body>
</html>
