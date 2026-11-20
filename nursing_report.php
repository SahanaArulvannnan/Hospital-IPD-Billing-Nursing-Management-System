<?php
/**
 * nursing_report.php
 * Nursing IPD Billing & Incentive Report with Date-Range Filter and Excel Export.
 * Displays the exact columns: pernr, lgart, begda, betrg, anzhl, zuord.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors',     '1');

session_start();
require_once 'config.php';
date_default_timezone_set('Asia/Kolkata');

/* ── Session Guard ── */
if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php?error=session_expired');
    exit;
}
if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time']) > SESSION_TIMEOUT) {
    session_unset();
    session_destroy();
    header('Location: login.php?error=session_expired');
    exit;
}
$_SESSION['login_time'] = time();
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

$username = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
$initials = strtoupper(substr($username, 0, 2));

/* ── Collect & Validate Date Filters ── */
// Default date range matches the query from the user's screenshot
$default_from = '2026-01-01';
$default_to   = '2026-09-30';

$is_submitted = isset($_GET['from_date']) || isset($_GET['to_date']);
$from_date    = trim($_GET['from_date'] ?? $default_from);
$to_date      = trim($_GET['to_date']   ?? $default_to);
$search_query = trim($_GET['search'] ?? '');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from_date)) {
    $from_date = $default_from;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to_date)) {
    $to_date = $default_to;
}

// Swap if reversed
if ($from_date > $to_date) {
    $temp = $from_date;
    $from_date = $to_date;
    $to_date = $temp;
}

/* ── Query Records from Oracle ── */
$records   = [];
$db_error  = null;
$total_amt = 0;

$conn = @oci_connect(DB_USERNAME, DB_PASSWORD, DB_TNS);
if (!$conn) {
    $e = oci_error();
    $db_error = 'Database connection error: ' . ($e['message'] ?? 'Could not connect to Oracle.');
} else {
    $sql = "
        SELECT 
            '400' || B.ID_NO_NAME AS PERNR,
            '5107' AS LGART,
            TO_CHAR(TRUNC(LAST_DAY(ADD_MONTHS(SYSDATE, -1))) + 1, 'DD-MM-YYYY HH24:MI:SS') AS BEGDA,
            ROUND(SUM(A.PAYBLE_AMOUNT)) AS BETRG,
            '' AS ANZHL,
            '' AS ZUORD
        FROM NGES_HIS_IPD_BILL_ITEM A, NGES_HIS_PERSON B
        WHERE TRUNC(A.BILL_DATE) BETWEEN TO_DATE(:from_date, 'YYYY-MM-DD') AND TO_DATE(:to_date, 'YYYY-MM-DD')
          AND LOWER(A.HEADER) = 'nursing'
          AND B.PID = A.PID
          AND B.ID_TYPE = '10'
          AND B.ID_NO_NAME IS NOT NULL
          AND EXISTS (
              SELECT 1 FROM NGES_HIS_HOSPITAL_DUE D
              WHERE D.BILL_NO = A.BILL_NO
          )
        GROUP BY B.ID_NO_NAME
        HAVING ROUND(SUM(A.PAYBLE_AMOUNT)) > 0
        ORDER BY B.ID_NO_NAME ASC
    ";

    $stmt = oci_parse($conn, $sql);
    if ($stmt) {
        oci_bind_by_name($stmt, ':from_date', $from_date);
        oci_bind_by_name($stmt, ':to_date', $to_date);

        $exec = @oci_execute($stmt);
        if ($exec) {
            while ($row = oci_fetch_assoc($stmt)) {
                $records[] = $row;
                $total_amt += (float)($row['BETRG'] ?? 0);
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

$total_count = count($records);
$avg_amt     = $total_count > 0 ? round($total_amt / $total_count) : 0;

$export_params = ['from_date' => $from_date, 'to_date' => $to_date, 'format' => 'xlsx'];
if ($search_query !== '') {
    $export_params['search'] = $search_query;
}
$export_excel_url = "export_nursing_excel.php?" . http_build_query($export_params);

$csv_params = $export_params;
$csv_params['format'] = 'csv';
$export_csv_url   = "export_nursing_excel.php?" . http_build_query($csv_params);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nursing Billing Report — Oracle Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary:       #4f6ef7;
            --primary-dark:  #3b55d4;
            --primary-light: #eff6ff;
            --excel-green:   #107c41;
            --excel-hover:   #0b5c2f;
            --excel-light:   #ecfdf5;
            --bg:            #f1f5f9;
            --white:         #ffffff;
            --border:        #e2e8f0;
            --text:          #0f172a;
            --muted:         #64748b;
            --card-shadow:   0 2px 14px rgba(0,0,0,.06);
            --nav-bg:        linear-gradient(135deg, #0d1b4b, #0a0f2e);
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Inter', system-ui, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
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
        .nav-brand { display: flex; align-items: center; gap: 12px; text-decoration: none; }
        .nav-logo {
            width: 34px; height: 34px;
            background: linear-gradient(135deg, #4f6ef7, #6b3cf7);
            border-radius: 9px;
            display: flex; align-items: center; justify-content: center;
            font-size: 16px;
        }
        .nav-brand span { font-size: 16px; font-weight: 700; color: #fff; letter-spacing: .2px; }
        .nav-right { display: flex; align-items: center; gap: 12px; }
        .nav-avatar {
            width: 34px; height: 34px;
            background: linear-gradient(135deg, #4f6ef7, #a78bfa);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 13px; font-weight: 700; color: #fff; letter-spacing: .5px;
        }
        .nav-name { font-size: 13.5px; font-weight: 500; color: rgba(255,255,255,.8); margin-right: 6px; }
        .nav-btn {
            height: 32px; padding: 0 14px;
            background: rgba(255,255,255,.1);
            border: 1px solid rgba(255,255,255,.2);
            border-radius: 7px;
            color: #fff; font-size: 12.5px; font-weight: 500;
            cursor: pointer; text-decoration: none;
            display: inline-flex; align-items: center; gap: 6px;
            transition: all .2s;
        }
        .nav-btn:hover { background: rgba(255,255,255,.2); }
        .nav-btn.active { background: #4f6ef7; border-color: #6b3cf7; font-weight: 600; }
        .nav-btn.excel  { background: rgba(16,124,65,0.3); border-color: rgba(16,124,65,0.6); color: #86efac; }
        .nav-btn.verify { background: rgba(16,185,129,0.25); border-color: rgba(16,185,129,0.4); }

        /* ── Container ── */
        .container { max-width: 1240px; margin: 28px auto 60px; padding: 0 24px; }

        /* ── Page Header ── */
        .page-header {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 24px; flex-wrap: wrap; gap: 16px;
        }
        .page-title h1 { font-size: 24px; font-weight: 700; color: var(--text); display: flex; align-items: center; gap: 10px; }
        .page-title p  { font-size: 13.5px; color: var(--muted); margin-top: 4px; }
        .header-actions { display: flex; gap: 10px; align-items: center; }

        /* ── Form Card ── */
        .filter-card {
            background: var(--white);
            border-radius: 14px;
            padding: 24px 28px;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border);
            margin-bottom: 24px;
        }
        .filter-header {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 18px; padding-bottom: 14px;
            border-bottom: 1px solid var(--border);
        }
        .filter-title {
            font-size: 15px; font-weight: 600; color: var(--text);
            display: flex; align-items: center; gap: 8px;
        }
        .filter-badge {
            background: var(--primary-light);
            color: var(--primary);
            font-size: 12px; font-weight: 600;
            padding: 3px 10px; border-radius: 20px;
        }

        .filter-form { display: grid; grid-template-columns: 1fr 1fr 1.2fr auto; gap: 16px; align-items: flex-end; }
        @media (max-width: 1024px) {
            .filter-form { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 600px) {
            .filter-form { grid-template-columns: 1fr; }
        }

        .form-group { display: flex; flex-direction: column; gap: 6px; }
        .form-label {
            font-size: 12.5px; font-weight: 600; color: var(--text);
            display: flex; align-items: center; gap: 6px;
        }
        .form-input {
            height: 42px; padding: 0 14px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 14px; font-family: inherit;
            color: var(--text); background: #f8fafc;
            outline: none; transition: all .2s;
        }
        .form-input:focus {
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(79,110,247,.15);
        }

        /* ── Buttons ── */
        .btn {
            height: 42px; padding: 0 20px;
            border-radius: 8px; font-size: 13.5px; font-weight: 600;
            cursor: pointer; text-decoration: none;
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            border: none; transition: all .2s; white-space: nowrap;
        }
        .btn-primary {
            background: var(--primary); color: #fff;
            box-shadow: 0 2px 8px rgba(79,110,247,.25);
        }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-excel {
            background: var(--excel-green); color: #fff;
            box-shadow: 0 2px 8px rgba(16,124,65,.25);
        }
        .btn-excel:hover { background: var(--excel-hover); }
        .btn-update {
            background: #0284c7; color: #fff;
            box-shadow: 0 2px 8px rgba(2,132,199,.25);
        }
        .btn-update:hover { background: #0369a1; }
        .btn-revert {
            background: #d97706; color: #fff;
            box-shadow: 0 2px 8px rgba(217,119,6,.25);
        }
        .btn-revert:hover { background: #b45309; }
        .btn-outline {
            background: #fff; color: var(--text);
            border: 1px solid var(--border);
        }
        .btn-outline:hover { background: #f8fafc; }

        /* ── Date Presets ── */
        .preset-row {
            display: flex; align-items: center; gap: 8px;
            margin-top: 14px; flex-wrap: wrap;
        }
        .preset-label { font-size: 12px; font-weight: 500; color: var(--muted); }
        .preset-btn {
            font-size: 11.5px; font-weight: 500; padding: 4px 10px;
            border-radius: 6px; background: #f1f5f9; border: 1px solid var(--border);
            color: var(--muted); cursor: pointer; transition: all .15s;
        }
        .preset-btn:hover { background: #e2e8f0; color: var(--text); }
        .preset-btn.active { background: #eff6ff; border-color: #bfdbfe; color: var(--primary); font-weight: 600; }

        /* ── Stats Grid ── */
        .stats-grid {
            display: grid; grid-template-columns: repeat(4, 1fr);
            gap: 16px; margin-bottom: 24px;
        }
        @media (max-width: 900px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 500px) { .stats-grid { grid-template-columns: 1fr; } }

        .stat-card {
            background: var(--white);
            border-radius: 12px;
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
        .stat-icon.blue   { background: #eff6ff; color: #2563eb; }
        .stat-icon.green  { background: #ecfdf5; color: #107c41; }
        .stat-icon.purple { background: #faf5ff; color: #7c3aed; }
        .stat-icon.amber  { background: #fffbeb; color: #d97706; }

        .stat-body h3 { font-size: 20px; font-weight: 700; color: var(--text); }
        .stat-body p  { font-size: 12px; font-weight: 500; color: var(--muted); margin-top: 2px; }

        /* ── Table Card ── */
        .table-card {
            background: var(--white);
            border-radius: 14px;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border);
            overflow: hidden;
        }
        .table-toolbar {
            padding: 16px 24px;
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; justify-content: space-between;
            gap: 16px; flex-wrap: wrap; background: #fafcff;
        }
        .table-title {
            font-size: 14.5px; font-weight: 600; color: var(--text);
            display: flex; align-items: center; gap: 10px;
        }
        .table-actions { display: flex; align-items: center; gap: 10px; }

        .search-box {
            position: relative; display: flex; align-items: center;
        }
        .search-box svg {
            position: absolute; left: 12px; color: var(--muted); pointer-events: none;
        }
        .search-input {
            height: 36px; padding: 0 12px 0 34px;
            border: 1px solid var(--border); border-radius: 7px;
            font-size: 13px; font-family: inherit; width: 220px;
            background: #fff; outline: none; transition: all .2s;
        }
        .search-input:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(79,110,247,.12); width: 260px; }

        .per-page-select {
            height: 36px; padding: 0 10px;
            border: 1px solid var(--border); border-radius: 7px;
            font-size: 13px; font-family: inherit; background: #fff; color: var(--text);
        }

        /* ── Table ── */
        .table-responsive { overflow-x: auto; width: 100%; }
        table.data-table {
            width: 100%; border-collapse: collapse; text-align: left;
            font-size: 13.5px;
        }
        table.data-table thead th {
            background: #0f172a;
            color: #f8fafc;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .6px;
            padding: 12px 18px;
            border-right: 1px solid rgba(255,255,255,.08);
            white-space: nowrap;
        }
        table.data-table thead th:last-child { border-right: none; }
        table.data-table thead th.text-center { text-align: center; }
        table.data-table thead th.text-right  { text-align: right; }

        table.data-table tbody tr {
            border-bottom: 1px solid var(--border);
            transition: background .15s;
        }
        table.data-table tbody tr:hover { background: #f8fafc; }
        table.data-table tbody td {
            padding: 11px 18px;
            color: var(--text);
            vertical-align: middle;
            white-space: nowrap;
        }
        table.data-table tbody td.text-center { text-align: center; }
        table.data-table tbody td.text-right  { text-align: right; }

        .cell-mono {
            font-family: 'JetBrains Mono', Consolas, monospace;
            font-size: 13px; font-weight: 600;
        }
        .badge-pernr {
            display: inline-flex; align-items: center;
            background: #eff6ff; color: #1e40af;
            border: 1px solid #bfdbfe;
            padding: 2px 8px; border-radius: 6px;
            font-family: 'JetBrains Mono', Consolas, monospace;
            font-size: 12.5px; font-weight: 600;
        }
        .badge-lgart {
            display: inline-flex; align-items: center;
            background: #f1f5f9; color: #475569;
            padding: 2px 8px; border-radius: 5px;
            font-size: 12px; font-weight: 600;
        }
        .amount-cell {
            font-family: 'JetBrains Mono', Consolas, monospace;
            font-size: 13.5px; font-weight: 700; color: #047857;
        }
        .null-tag {
            color: #94a3b8; font-style: italic; font-size: 12px;
            background: #f1f5f9; padding: 2px 6px; border-radius: 4px;
        }

        /* Table Footer */
        table.data-table tfoot tr {
            background: #f8fafc;
            border-top: 2px solid #cbd5e1;
            font-weight: 700;
        }
        table.data-table tfoot td {
            padding: 13px 18px;
            font-size: 13.5px;
            color: var(--text);
        }

        /* ── Pagination ── */
        .pagination-bar {
            padding: 16px 24px;
            display: flex; align-items: center; justify-content: space-between;
            border-top: 1px solid var(--border); background: #fafcff;
            flex-wrap: wrap; gap: 12px;
        }
        .pagination-info { font-size: 13px; color: var(--muted); }
        .pagination-controls { display: flex; align-items: center; gap: 6px; }
        .page-btn {
            height: 32px; min-width: 32px; padding: 0 8px;
            border: 1px solid var(--border); border-radius: 6px;
            background: #fff; color: var(--text);
            font-size: 12.5px; font-weight: 500; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center;
            transition: all .15s;
        }
        .page-btn:hover:not(:disabled) { background: #f1f5f9; border-color: #cbd5e1; }
        .page-btn.active {
            background: var(--primary); border-color: var(--primary);
            color: #fff; font-weight: 600;
        }
        .page-btn:disabled { opacity: .45; cursor: not-allowed; }

        /* ── Error Banner ── */
        .alert-error {
            background: #fef2f2; border: 1px solid #fecaca;
            color: #b91c1c; border-radius: 10px;
            padding: 16px 20px; margin-bottom: 24px;
            font-size: 14px; display: flex; align-items: center; gap: 10px;
        }

        /* ── Modal Overlay & Card ── */
        .modal-overlay {
            position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(15, 23, 42, 0.65);
            backdrop-filter: blur(4px);
            z-index: 9999;
            display: none; align-items: center; justify-content: center;
            padding: 20px;
        }
        .modal-overlay.active {
            display: flex !important;
        }
        .modal-card {
            background: #fff;
            border-radius: 14px;
            width: 100%; max-width: 600px;
            box-shadow: 0 20px 40px rgba(0,0,0,.25);
            overflow: hidden;
            transform: translateY(20px) scale(.98);
            transition: transform .25s ease;
        }
        .modal-overlay.active .modal-card {
            transform: translateY(0) scale(1);
        }
        .modal-header {
            padding: 18px 24px;
            background: #f8fafc;
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; justify-content: space-between;
        }
        .modal-title {
            display: flex; align-items: center; gap: 12px;
        }
        .modal-icon {
            width: 40px; height: 40px; border-radius: 10px;
            background: #e0f2fe; color: #0284c7;
            display: flex; align-items: center; justify-content: center;
            font-size: 20px; flex-shrink: 0;
        }
        .modal-title h3 { font-size: 16.5px; font-weight: 700; color: #0f172a; }
        .modal-title p { font-size: 12.5px; color: var(--muted); margin-top: 2px; }
        .modal-close {
            background: transparent; border: none; font-size: 20px; color: var(--muted);
            cursor: pointer; padding: 6px; border-radius: 6px; line-height: 1;
        }
        .modal-close:hover { background: #e2e8f0; color: #0f172a; }
        .modal-body { padding: 22px 24px; }
        .modal-alert-info {
            background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px;
            padding: 12px 16px; margin-bottom: 16px; font-size: 13.5px; color: #166534;
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;
        }
        .modal-badge {
            background: #dcfce7; color: #15803d; font-weight: 700; font-size: 12px;
            padding: 3px 10px; border-radius: 20px;
        }
        .modal-summary-box {
            background: #f8fafc; border: 1px solid var(--border); border-radius: 10px;
            padding: 16px 18px; margin-bottom: 16px; font-size: 13.5px; color: #334155; line-height: 1.5;
        }
        .modal-summary-box.warning {
            background: #fffbeb; border-color: #fde68a; color: #78350f;
        }
        .summary-points {
            margin: 10px 0 0 18px; font-size: 13px; color: #475569;
        }
        .summary-points li { margin-bottom: 6px; }
        .modal-footer {
            padding: 16px 24px;
            background: #f8fafc;
            border-top: 1px solid var(--border);
            display: flex; align-items: center; justify-content: flex-end; gap: 10px;
        }
        .spinner {
            width: 32px; height: 32px; border: 3.5px solid #e0f2fe;
            border-top-color: #0284c7; border-radius: 50%;
            animation: spin 0.8s linear infinite; margin: 0 auto;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* ── Success Banner ── */
        .alert-success-banner {
            background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 12px;
            padding: 16px 20px; margin-bottom: 24px;
            box-shadow: 0 4px 16px rgba(16,185,129,.1);
            animation: fadeInDown .3s ease;
        }
        .alert-success-banner.revert-banner {
            background: #fffbeb; border-color: #fcd34d;
        }
        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .banner-header {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 8px;
        }
        .banner-title {
            display: flex; align-items: center; gap: 10px;
            font-size: 15px; font-weight: 700; color: #065f46;
        }
        .revert-banner .banner-title { color: #b45309; }
        .banner-close {
            background: transparent; border: none; font-size: 18px; color: #047857;
            cursor: pointer; line-height: 1; padding: 4px; border-radius: 4px;
        }
        .revert-banner .banner-close { color: #b45309; }
        .banner-close:hover { background: rgba(0,0,0,0.06); }
        .banner-content p {
            font-size: 13.5px; color: #047857; line-height: 1.5; margin-bottom: 12px;
        }
        .revert-banner .banner-content p { color: #92400e; }
        .banner-stats-pills {
            display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
        }
        .pill-stat {
            background: #ffffff; border: 1px solid #a7f3d0; border-radius: 20px;
            padding: 4px 12px; font-size: 12px; color: #065f46; font-weight: 500;
        }
        .pill-stat.warning {
            border-color: #fde68a; color: #92400e;
        }
        .pill-stat strong {
            font-weight: 700; margin-right: 2px;
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="nav">
    <a href="dashboard.php" class="nav-brand">
        <div class="nav-logo">🗄️</div>
        <span>Oracle Portal</span>
    </a>
    <div class="nav-right">
        <div class="nav-avatar"><?= $initials ?></div>
        <span class="nav-name"><?= $username ?></span>
        <a href="dashboard.php" class="nav-btn">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="3" width="7" height="7"></rect>
                <rect x="14" y="3" width="7" height="7"></rect>
                <rect x="14" y="14" width="7" height="7"></rect>
                <rect x="3" y="14" width="7" height="7"></rect>
            </svg>
            Dashboard
        </a>
        <a href="nursing_report.php" class="nav-btn active">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="12" y1="18" x2="12" y2="12"></line>
                <line x1="9" y1="15" x2="15" y2="15"></line>
            </svg>
            Nursing Report
        </a>
        <a href="employee_report.php" class="nav-btn excel">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
            </svg>
            Employee Reports
        </a>
        <a href="employee_verify.php" class="nav-btn verify">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 3H8a1 1 0 0 0-1 1v3h10V4a1 1 0 0 0-1-1z"/>
            </svg>
            Register Employee
        </a>
        <a href="dashboard.php?logout=1" class="nav-btn">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            Sign Out
        </a>
    </div>
</nav>

<div class="container">

    <!-- Page Header -->
    <div class="page-header">
        <div class="page-title">
            <h1>
                <span>🏥</span>
                Nursing IPD Billing &amp; Incentive Report
            </h1>
            <p>
                Generate SAP HR payroll incentive reports and export to Excel.
            </p>
        </div>
        <div class="header-actions">
            <button type="button" class="btn btn-update" id="openUpdateModalBtn" onclick="openUpdateModal()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/>
                </svg>
                Update Database
            </button>
            <button type="button" class="btn btn-revert" id="openRevertModalBtn" onclick="openRevertModal()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="1 4 1 10 7 10"></polyline>
                    <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                </svg>
                Revert Update
            </button>
            <a href="<?= htmlspecialchars($export_excel_url) ?>" class="btn btn-excel" id="mainExportExcelBtn">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Export to Excel
            </a>
            <button type="button" class="btn btn-mail" id="openEmailModalBtn" onclick="triggerNursingEmailModal()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                    <polyline points="22,6 12,13 2,6"></polyline>
                </svg>
                Send as Email
            </button>
        </div>
    </div>

    <!-- Update Database Result Banner -->
    <div id="updateResultBanner" style="display: none;"></div>

    <!-- Error Banner if any -->
    <?php if ($db_error): ?>
    <div class="alert-error">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line>
        </svg>
        <div><strong>Database Error:</strong> <?= htmlspecialchars($db_error) ?></div>
    </div>
    <?php endif; ?>

    <!-- Filter Form Card -->
    <div class="filter-card">
        <div class="filter-header">
            <div class="filter-title">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
                </svg>
                Date Range Filter
            </div>
        </div>

        <form method="GET" action="nursing_report.php" class="filter-form" id="filterForm">
            <div class="form-group">
                <label for="from_date" class="form-label">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                    From Date
                </label>
                <input type="date" id="from_date" name="from_date" class="form-input" value="<?= htmlspecialchars($from_date) ?>" required>
            </div>

            <div class="form-group">
                <label for="to_date" class="form-label">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                    To Date
                </label>
                <input type="date" id="to_date" name="to_date" class="form-input" value="<?= htmlspecialchars($to_date) ?>" required>
            </div>

            <div class="form-group">
                <label for="filter_search" class="form-label">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    Search Filter (Optional)
                </label>
                <input type="text" id="filter_search" name="search" class="form-input" placeholder="e.g. 40030150 or 282" value="<?= htmlspecialchars($search_query) ?>">
            </div>

            <button type="submit" class="btn btn-primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
                Generate Report
            </button>
        </form>

        <!-- Quick Date Range Shortcuts -->
        <div class="preset-row">
            <span class="preset-label">Quick Ranges:</span>
            <button type="button" class="preset-btn" onclick="setRange('<?= date('Y-m-01') ?>', '<?= date('Y-m-d') ?>')">
                This Month
            </button>
            <button type="button" class="preset-btn" onclick="setRange('<?= date('Y-m-01', strtotime('first day of last month')) ?>', '<?= date('Y-m-t', strtotime('last month')) ?>')">
                Last Month
            </button>
            <button type="button" class="preset-btn" onclick="setRange('2026-01-01', '<?= date('Y-m-d') ?>')">
                Year 2026 YTD
            </button>
            <button type="button" class="preset-btn" onclick="setRange('2026-01-01', '2026-12-31')">
                Full Year 2026
            </button>
        </div>
    </div>

    <!-- Stats Summary Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon blue">👥</div>
            <div class="stat-body">
                <h3><?= number_format($total_count) ?></h3>
                <p>Total Personnel</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green">💰</div>
            <div class="stat-body">
                <h3>₹ <?= number_format($total_amt) ?></h3>
                <p>Total Payable Amount</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon purple">🏷️</div>
            <div class="stat-body">
                <h3>5107</h3>
                <p>Wage Type</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon amber">📅</div>
            <div class="stat-body">
                <h3><?= !empty($records[0]['BEGDA']) ? htmlspecialchars(substr($records[0]['BEGDA'], 0, 10)) : date('01-m-Y') ?></h3>
                <p>Effective Date</p>
            </div>
        </div>
    </div>

    <!-- Results Table Card -->
    <div class="table-card">
        <div class="table-toolbar">
            <div class="table-title">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line>
                    <line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line>
                </svg>
                <span>Report Records</span>
                <span id="tableRecordCount" style="font-size: 12px; background: #e2e8f0; color: #475569; padding: 3px 10px; border-radius: 12px; font-weight: 600; transition: all .2s;">
                    <?= number_format($total_count) ?> rows
                </span>
            </div>

            <div class="table-actions">
                <div class="search-box" style="position: relative; width: 280px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--muted); pointer-events: none;">
                        <circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    <input type="text" id="tableSearch" class="search-input" placeholder="Quick search in table (PERNR, amount...)"
                           value="<?= htmlspecialchars($search_query) ?>"
                           autocomplete="off"
                           style="width: 100%; height: 38px; padding: 0 32px 0 34px; border: 1.5px solid var(--border); border-radius: 8px; font-size: 13px; font-family: inherit; background: #fff; outline: none; transition: all .2s;">
                    <button type="button" id="searchClearBtn" onclick="clearSearch()" title="Clear search"
                            style="display: <?= $search_query !== '' ? 'inline-flex' : 'none' ?>; position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: #e2e8f0; border: none; width: 20px; height: 20px; border-radius: 50%; color: #475569; font-size: 11px; cursor: pointer; align-items: center; justify-content: center; line-height: 1;">✕</button>
                </div>

                <select id="perPage" class="per-page-select" onchange="changePerPage()">
                    <option value="25">25 per page</option>
                    <option value="50" selected>50 per page</option>
                    <option value="100">100 per page</option>
                    <option value="999999">Show All</option>
                </select>
            </div>
        </div>

        <div class="table-responsive">
            <table class="data-table" id="dataTable">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 50px;">#</th>
                        <th class="text-center">pernr</th>
                        <th class="text-center">lgart</th>
                        <th class="text-center">begda</th>
                        <th class="text-right">betrg</th>
                        <th class="text-center">anzhl</th>
                        <th class="text-center">zuord</th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <?php if (empty($records)): ?>
                    <tr id="noDataRow">
                        <td colspan="7" style="text-align: center; padding: 40px 20px; color: #64748b;">
                            <div style="font-size: 32px; margin-bottom: 8px;">📭</div>
                            <div style="font-size: 15px; font-weight: 600; color: #1e293b;">No records found for this date range</div>
                            <p style="font-size: 13px; margin-top: 4px;">Select a valid date range (e.g. 01-01-2026 to 01-10-2026) and click "Generate Report".</p>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($records as $index => $row): ?>
                    <tr data-index="<?= $index ?>" class="data-row"
                        data-pernr="<?= htmlspecialchars($row['PERNR'] ?? '') ?>"
                        data-lgart="<?= htmlspecialchars($row['LGART'] ?? '') ?>"
                        data-begda="<?= htmlspecialchars($row['BEGDA'] ?? '') ?>"
                        data-amount="<?= htmlspecialchars($row['BETRG'] ?? '0') ?>">
                        <td class="text-center row-num" style="color: var(--muted); font-size: 12px;"><?= $index + 1 ?></td>
                        <td class="text-center">
                            <span class="badge-pernr"><?= htmlspecialchars($row['PERNR'] ?? '') ?></span>
                        </td>
                        <td class="text-center">
                            <span class="badge-lgart"><?= htmlspecialchars($row['LGART'] ?? '') ?></span>
                        </td>
                        <td class="text-center cell-mono">
                            <?= htmlspecialchars($row['BEGDA'] ?? '') ?>
                        </td>
                        <td class="text-right amount-cell">
                            <?= htmlspecialchars($row['BETRG'] ?? '0') ?>
                        </td>
                        <td class="text-center" style="color: #94a3b8; font-weight: 500;">
                            —
                        </td>
                        <td class="text-center" style="color: #94a3b8; font-weight: 500;">
                            —
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <!-- Empty search result row (hidden by default) -->
                    <tr id="noSearchRow" style="display:none;">
                        <td colspan="7" style="text-align: center; padding: 45px 20px; color: #64748b;">
                            <div style="font-size: 32px; margin-bottom: 8px;">🔍</div>
                            <div style="font-size: 15px; font-weight: 600; color: #1e293b;">No records match "<span id="noSearchQuery" style="color: #2563eb;"></span>"</div>
                            <p style="font-size: 13px; margin-top: 4px; margin-bottom: 14px;">Try a different search term — search by Personnel number (PERNR) or amount.</p>
                            <button type="button" class="btn btn-outline" onclick="clearSearch()" style="height: 32px; padding: 0 14px; font-size: 12.5px; display: inline-flex;">Clear Search</button>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($records)): ?>
                <tfoot id="tableFoot">
                    <tr>
                        <td colspan="4" style="text-align: right; text-transform: uppercase; letter-spacing: .5px; font-weight: 700;">
                            Total Sum:
                        </td>
                        <td class="text-right amount-cell" id="footerTotalAmount" style="font-size: 14.5px; color: #047857;">
                            <?= number_format($total_amt) ?>
                        </td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>

        <!-- Pagination Controls -->
        <?php if (!empty($records)): ?>
        <div class="pagination-bar">
            <div class="pagination-info" id="paginationInfo">
                Showing 1 to <?= min(50, $total_count) ?> of <?= number_format($total_count) ?> entries
            </div>
            <div class="pagination-controls" id="paginationControls">
                <!-- Injected via JavaScript -->
            </div>
        </div>
        <?php endif; ?>
    </div>

</div>

<!-- Update Database Confirmation Modal -->
<div id="updateModal" class="modal-overlay">
    <div class="modal-card" style="max-width: 420px; border-radius: 12px;">
        <div class="modal-header" style="padding: 16px 20px;">
            <div class="modal-title">
                <div class="modal-icon" style="width: 34px; height: 34px; font-size: 16px;">🔄</div>
                <div>
                    <h3 style="font-size: 16px;">Confirm Update</h3>
                </div>
            </div>
            <button type="button" class="modal-close" onclick="closeUpdateModal()">✕</button>
        </div>
        <div class="modal-body" style="padding: 20px 24px; text-align: center;">
            <p style="font-size: 15px; color: #1e293b; font-weight: 500; margin: 8px 0;">
                Are you sure you want to update the database?
            </p>
            <div id="modalLoadingState" style="display: none; text-align: center; padding: 12px 0;">
                <div class="spinner"></div>
                <div style="font-size: 13.5px; font-weight: 600; color: #0284c7; margin-top: 10px;">Updating database... Please wait...</div>
            </div>
            <div id="modalErrorState" style="display: none; margin-top: 12px;" class="alert-error"></div>
        </div>
        <div class="modal-footer" id="modalFooterActions" style="padding: 14px 20px; justify-content: center; gap: 12px;">
            <button type="button" class="btn btn-outline" onclick="closeUpdateModal()" style="min-width: 100px;">Cancel</button>
            <button type="button" class="btn btn-update" id="confirmUpdateBtn" onclick="executeDatabaseUpdate()" style="min-width: 140px;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                Confirm Update
            </button>
        </div>
    </div>
</div>

<!-- Revert Database Confirmation Modal -->
<div id="revertModal" class="modal-overlay">
    <div class="modal-card" style="max-width: 420px; border-radius: 12px;">
        <div class="modal-header" style="border-left: 4px solid #d97706; padding: 16px 20px;">
            <div class="modal-title">
                <div class="modal-icon" style="background: #fef3c7; color: #d97706; width: 34px; height: 34px; font-size: 16px;">↩️</div>
                <div>
                    <h3 style="font-size: 16px;">Confirm Revert</h3>
                </div>
            </div>
            <button type="button" class="modal-close" onclick="closeRevertModal()">✕</button>
        </div>
        <div class="modal-body" style="padding: 20px 24px; text-align: center;">
            <p style="font-size: 15px; color: #1e293b; font-weight: 500; margin: 8px 0;">
                Are you sure you want to revert the database updates?
            </p>
            <div id="revertLoadingState" style="display: none; text-align: center; padding: 12px 0;">
                <div class="spinner" style="border-top-color: #d97706;"></div>
                <div style="font-size: 13.5px; font-weight: 600; color: #d97706; margin-top: 10px;">Reverting database... Please wait...</div>
            </div>
            <div id="revertErrorState" style="display: none; margin-top: 12px;" class="alert-error"></div>
        </div>
        <div class="modal-footer" id="revertFooterActions" style="padding: 14px 20px; justify-content: center; gap: 12px;">
            <button type="button" class="btn btn-outline" onclick="closeRevertModal()" style="min-width: 100px;">Cancel</button>
            <button type="button" class="btn btn-revert" id="confirmRevertBtn" onclick="executeDatabaseRevert()" style="min-width: 140px;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
                Confirm Revert
            </button>
        </div>
    </div>
</div>

<script>
    // Quick Date Range helper
    function setRange(from, to) {
        document.getElementById('from_date').value = from;
        document.getElementById('to_date').value = to;
        document.getElementById('filterForm').submit();
    }

    // Client-side Search and Pagination
    const rows              = Array.from(document.querySelectorAll('.data-row'));
    const noSearchRow       = document.getElementById('noSearchRow');
    const noSearchQuery     = document.getElementById('noSearchQuery');
    const searchInput       = document.getElementById('tableSearch');
    const searchClearBtn    = document.getElementById('searchClearBtn');
    const tableRecordCount  = document.getElementById('tableRecordCount');
    const paginationInfo    = document.getElementById('paginationInfo');
    const paginationControls = document.getElementById('paginationControls');
    const tableFoot         = document.getElementById('tableFoot');
    const footerTotalAmount = document.getElementById('footerTotalAmount');
    const mainExportExcelBtn = document.getElementById('mainExportExcelBtn');

    let filteredRows = [...rows];
    let currentPage  = 1;
    let perPage      = 50;

    function getRowSearchText(row) {
        const pernr  = (row.dataset.pernr  || '').toLowerCase();
        const lgart  = (row.dataset.lgart  || '').toLowerCase();
        const begda  = (row.dataset.begda  || '').toLowerCase();
        const amount = (row.dataset.amount || '').toLowerCase();
        return pernr + ' ' + lgart + ' ' + begda + ' ' + amount + ' ' + (row.innerText || '').toLowerCase();
    }

    function filterTable() {
        if (!rows.length) return;
        const term = searchInput ? searchInput.value.trim().toLowerCase() : '';

        if (searchClearBtn) {
            searchClearBtn.style.display = term.length > 0 ? 'inline-flex' : 'none';
        }

        const tokens = term.split(/\s+/).filter(Boolean);

        if (tokens.length === 0) {
            filteredRows = [...rows];
        } else {
            filteredRows = rows.filter(r => {
                const text = getRowSearchText(r);
                return tokens.every(tok => text.indexOf(tok) > -1);
            });
        }

        currentPage = 1;
        renderTable(term);

        // Sync main Export to Excel button URL with current search query
        if (mainExportExcelBtn) {
            try {
                const url = new URL(mainExportExcelBtn.href, window.location.origin);
                if (term) {
                    url.searchParams.set('search', searchInput.value.trim());
                } else {
                    url.searchParams.delete('search');
                }
                mainExportExcelBtn.href = url.pathname + url.search;
            } catch(e) {}
        }
    }

    function renderTable(term = '') {
        if (!rows.length) return;

        const total      = filteredRows.length;
        const totalPages = Math.ceil(total / perPage) || 1;
        if (currentPage > totalPages) currentPage = totalPages;
        if (currentPage < 1) currentPage = 1;

        const startIdx = (currentPage - 1) * perPage;
        const endIdx   = Math.min(startIdx + perPage, total);

        // Hide all rows
        rows.forEach(r => r.style.display = 'none');

        // Show only current page slice and update row index #
        for (let i = startIdx; i < endIdx; i++) {
            const tr = filteredRows[i];
            tr.style.display = '';
            const numCell = tr.querySelector('.row-num');
            if (numCell) {
                numCell.textContent = (i + 1);
            }
        }

        // Toggle "no results" row
        if (noSearchRow) {
            if (total === 0 && rows.length > 0) {
                noSearchRow.style.display = '';
                if (noSearchQuery && searchInput) {
                    noSearchQuery.textContent = searchInput.value.trim();
                }
            } else {
                noSearchRow.style.display = 'none';
            }
        }

        // Dynamic Record Count Badge
        if (tableRecordCount) {
            if (!term) {
                tableRecordCount.textContent = rows.length + ' rows';
                tableRecordCount.style.background = '#e2e8f0';
                tableRecordCount.style.color = '#475569';
            } else {
                tableRecordCount.textContent = total + ' of ' + rows.length + ' found';
                tableRecordCount.style.background = total > 0 ? '#dcfce7' : '#fee2e2';
                tableRecordCount.style.color = total > 0 ? '#15803d' : '#b91c1c';
            }
        }

        // Dynamic Footer Total Sum
        if (footerTotalAmount) {
            if (total === 0) {
                if (tableFoot) tableFoot.style.display = 'none';
            } else {
                if (tableFoot) tableFoot.style.display = '';
                const filteredSum = filteredRows.reduce((acc, r) => acc + (parseFloat(r.dataset.amount) || 0), 0);
                footerTotalAmount.textContent = Number(filteredSum).toLocaleString();
            }
        }

        // Update info text
        if (paginationInfo) {
            if (total === 0) {
                paginationInfo.textContent = 'Showing 0 of 0 entries';
            } else {
                paginationInfo.textContent = `Showing ${startIdx + 1} to ${endIdx} of ${total} entries`;
            }
        }

        // Render pagination buttons
        renderPaginationButtons(totalPages);
    }

    function renderPaginationButtons(totalPages) {
        if (!paginationControls) return;
        paginationControls.innerHTML = '';
        if (totalPages <= 1) return;

        const createBtn = (label, page, disabled = false, active = false) => {
            const btn = document.createElement('button');
            btn.className = `page-btn ${active ? 'active' : ''}`;
            btn.innerHTML = label;
            btn.disabled = disabled;
            btn.onclick = () => {
                currentPage = page;
                renderTable(searchInput ? searchInput.value.trim().toLowerCase() : '');
            };
            return btn;
        };

        // First & Prev
        paginationControls.appendChild(createBtn('«', 1, currentPage === 1));
        paginationControls.appendChild(createBtn('‹', currentPage - 1, currentPage === 1));

        // Page window
        let startPage = Math.max(1, currentPage - 2);
        let endPage   = Math.min(totalPages, currentPage + 2);

        if (startPage > 1) {
            paginationControls.appendChild(createBtn('1', 1));
            if (startPage > 2) {
                const ellipsis = document.createElement('span');
                ellipsis.style.padding = '0 4px';
                ellipsis.style.color = '#94a3b8';
                ellipsis.textContent = '...';
                paginationControls.appendChild(ellipsis);
            }
        }

        for (let p = startPage; p <= endPage; p++) {
            paginationControls.appendChild(createBtn(p, p, false, p === currentPage));
        }

        if (endPage < totalPages) {
            if (endPage < totalPages - 1) {
                const ellipsis = document.createElement('span');
                ellipsis.style.padding = '0 4px';
                ellipsis.style.color = '#94a3b8';
                ellipsis.textContent = '...';
                paginationControls.appendChild(ellipsis);
            }
            paginationControls.appendChild(createBtn(totalPages, totalPages));
        }

        // Next & Last
        paginationControls.appendChild(createBtn('›', currentPage + 1, currentPage === totalPages));
        paginationControls.appendChild(createBtn('»', totalPages, currentPage === totalPages));
    }

    function changePerPage() {
        perPage = parseInt(document.getElementById('perPage').value, 10);
        currentPage = 1;
        renderTable(searchInput ? searchInput.value.trim().toLowerCase() : '');
    }

    function clearSearch() {
        if (searchInput) {
            searchInput.value = '';
            filterTable();
            searchInput.focus();
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            filterTable();
        });
        searchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                clearSearch();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                filterTable();
                return false;
            }
        });
    }

    // Run on initial load
    function initPage() {
        filterTable();
        const updateBtn = document.getElementById('openUpdateModalBtn');
        if (updateBtn) {
            updateBtn.onclick = function(e) {
                if (e) e.preventDefault();
                openUpdateModal();
            };
        }
        const revertBtn = document.getElementById('openRevertModalBtn');
        if (revertBtn) {
            revertBtn.onclick = function(e) {
                if (e) e.preventDefault();
                openRevertModal();
            };
        }
    }
    document.addEventListener('DOMContentLoaded', initPage);
    if (document.readyState === 'complete' || document.readyState === 'interactive') {
        initPage();
    }

    // ── Update Database Modal & AJAX ──
    function openUpdateModal() {
        const updateModal        = document.getElementById('updateModal');
        const modalLoadingState  = document.getElementById('modalLoadingState');
        const modalErrorState    = document.getElementById('modalErrorState');
        const modalFooterActions = document.getElementById('modalFooterActions');
        const modalDateRange     = document.getElementById('modalDateRange');

        if (!updateModal) {
            console.error('Error: updateModal element not found');
            return;
        }

        // Sync date range display with current form values
        const fromDateInput = document.getElementById('from_date');
        const toDateInput   = document.getElementById('to_date');
        if (modalDateRange && fromDateInput && toDateInput) {
            modalDateRange.textContent = fromDateInput.value + ' to ' + toDateInput.value;
        }

        if (modalLoadingState)  modalLoadingState.style.display = 'none';
        if (modalErrorState) {
            modalErrorState.style.display = 'none';
            modalErrorState.textContent = '';
        }
        if (modalFooterActions) modalFooterActions.style.display = 'flex';

        updateModal.style.display = 'flex';
        updateModal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    function closeUpdateModal() {
        const updateModal = document.getElementById('updateModal');
        if (!updateModal) return;
        updateModal.classList.remove('active');
        updateModal.style.display = 'none';
        document.body.style.overflow = '';
    }

    // ── Revert Database Modal & AJAX ──
    function openRevertModal() {
        const revertModal        = document.getElementById('revertModal');
        const revertLoadingState  = document.getElementById('revertLoadingState');
        const revertErrorState    = document.getElementById('revertErrorState');
        const revertFooterActions = document.getElementById('revertFooterActions');
        const revertModalDateRange = document.getElementById('revertModalDateRange');

        if (!revertModal) {
            console.error('Error: revertModal element not found');
            return;
        }

        const fromDateInput = document.getElementById('from_date');
        const toDateInput   = document.getElementById('to_date');
        if (revertModalDateRange && fromDateInput && toDateInput) {
            revertModalDateRange.textContent = fromDateInput.value + ' to ' + toDateInput.value;
        }

        if (revertLoadingState)  revertLoadingState.style.display = 'none';
        if (revertErrorState) {
            revertErrorState.style.display = 'none';
            revertErrorState.textContent = '';
        }
        if (revertFooterActions) revertFooterActions.style.display = 'flex';

        revertModal.style.display = 'flex';
        revertModal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    function closeRevertModal() {
        const revertModal = document.getElementById('revertModal');
        if (!revertModal) return;
        revertModal.classList.remove('active');
        revertModal.style.display = 'none';
        document.body.style.overflow = '';
    }

    function closeResultBanner() {
        const updateResultBanner = document.getElementById('updateResultBanner');
        if (updateResultBanner) updateResultBanner.style.display = 'none';
    }

    // Close modals on Escape or clicking outside
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeUpdateModal();
            closeRevertModal();
        }
    });

    document.addEventListener('click', (e) => {
        const updateModal = document.getElementById('updateModal');
        if (updateModal && e.target === updateModal) {
            closeUpdateModal();
        }
        const revertModal = document.getElementById('revertModal');
        if (revertModal && e.target === revertModal) {
            closeRevertModal();
        }
    });

    async function executeDatabaseUpdate() {
        const modalLoadingState  = document.getElementById('modalLoadingState');
        const modalErrorState    = document.getElementById('modalErrorState');
        const modalFooterActions = document.getElementById('modalFooterActions');
        const updateResultBanner = document.getElementById('updateResultBanner');

        const fromDateInput = document.getElementById('from_date');
        const toDateInput   = document.getElementById('to_date');
        const fromDate = fromDateInput ? fromDateInput.value : '';
        const toDate   = toDateInput   ? toDateInput.value   : '';

        if (!fromDate || !toDate) {
            alert('Please select both From Date and To Date before updating the database.');
            return;
        }

        // Show loading state
        if (modalLoadingState)  modalLoadingState.style.display = 'block';
        if (modalFooterActions) modalFooterActions.style.display = 'none';
        if (modalErrorState)    modalErrorState.style.display = 'none';

        try {
            const formData = new URLSearchParams();
            formData.append('from_date', fromDate);
            formData.append('to_date', toDate);

            const response = await fetch('update_nursing_db.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: formData.toString()
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                throw new Error(data.error || 'Failed to update database.');
            }

            // Success! Close modal
            closeUpdateModal();

            // Render clean abstracted success banner
            if (updateResultBanner) {
                const c = data.counts || {};
                updateResultBanner.innerHTML = `
                    <div class="alert-success-banner">
                        <div class="banner-header">
                            <div class="banner-title">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                                    <polyline points="22 4 12 14.01 9 11.01"></polyline>
                                </svg>
                                <span>Database Updated Successfully</span>
                            </div>
                            <button type="button" class="banner-close" onclick="closeResultBanner()" title="Dismiss">✕</button>
                        </div>
                        <div class="banner-content">
                            <p>
                                Salary recovery and update date (DD/MM/YYYY) have been successfully recorded for the period <strong>${data.from_date}</strong> to <strong>${data.to_date}</strong>.
                            </p>
                            <div class="banner-stats-pills">
                                <span class="pill-stat"><strong>${(c.bill_item || 0).toLocaleString()}</strong> IPD Bill Items Updated</span>
                                <span class="pill-stat"><strong>${(c.credit_bill || 0).toLocaleString()}</strong> Credit Bills Processed</span>
                                <span class="pill-stat"><strong>${(c.hospital_due || 0).toLocaleString()}</strong> Dues Cleared</span>
                            </div>
                        </div>
                    </div>
                `;
                updateResultBanner.style.display = 'block';
                updateResultBanner.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

        } catch (err) {
            if (modalLoadingState)  modalLoadingState.style.display = 'none';
            if (modalFooterActions) modalFooterActions.style.display = 'flex';
            if (modalErrorState) {
                modalErrorState.innerHTML = `<strong>Update Failed:</strong> ${err.message}`;
                modalErrorState.style.display = 'flex';
            }
        }
    }

    async function executeDatabaseRevert() {
        const revertLoadingState  = document.getElementById('revertLoadingState');
        const revertErrorState    = document.getElementById('revertErrorState');
        const revertFooterActions = document.getElementById('revertFooterActions');
        const updateResultBanner  = document.getElementById('updateResultBanner');

        const fromDateInput = document.getElementById('from_date');
        const toDateInput   = document.getElementById('to_date');
        const fromDate = fromDateInput ? fromDateInput.value : '';
        const toDate   = toDateInput   ? toDateInput.value   : '';

        if (!fromDate || !toDate) {
            alert('Please select both From Date and To Date before reverting the database.');
            return;
        }

        if (revertLoadingState)  revertLoadingState.style.display = 'block';
        if (revertFooterActions) revertFooterActions.style.display = 'none';
        if (revertErrorState)    revertErrorState.style.display = 'none';

        try {
            const formData = new URLSearchParams();
            formData.append('from_date', fromDate);
            formData.append('to_date', toDate);

            const response = await fetch('revert_nursing_db.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: formData.toString()
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                throw new Error(data.error || 'Failed to revert database updates.');
            }

            // Success! Close modal
            closeRevertModal();

            // Render clean abstracted revert success banner
            if (updateResultBanner) {
                const c = data.counts || {};
                updateResultBanner.innerHTML = `
                    <div class="alert-success-banner revert-banner">
                        <div class="banner-header">
                            <div class="banner-title">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                    <polyline points="1 4 1 10 7 10"></polyline>
                                    <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                                </svg>
                                <span>Database Updates Reverted Successfully</span>
                            </div>
                            <button type="button" class="banner-close" onclick="closeResultBanner()" title="Dismiss">✕</button>
                        </div>
                        <div class="banner-content">
                            <p>
                                Salary recovery updates for the period <strong>${data.from_date}</strong> to <strong>${data.to_date}</strong> have been restored to their original state.
                            </p>
                            <div class="banner-stats-pills">
                                <span class="pill-stat warning"><strong>${(c.bill_item || 0).toLocaleString()}</strong> IPD Bill Items Restored</span>
                                <span class="pill-stat warning"><strong>${(c.credit_bill || 0).toLocaleString()}</strong> Credit Bills Restored</span>
                                <span class="pill-stat warning"><strong>${(c.hospital_due || 0).toLocaleString()}</strong> Dues Re-opened</span>
                            </div>
                        </div>
                    </div>
                `;
                updateResultBanner.style.display = 'block';
                updateResultBanner.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

        } catch (err) {
            if (revertLoadingState)  revertLoadingState.style.display = 'none';
            if (revertFooterActions) revertFooterActions.style.display = 'flex';
            if (revertErrorState) {
                revertErrorState.innerHTML = `<strong>Revert Failed:</strong> ${err.message}`;
                revertErrorState.style.display = 'flex';
            }
        }
    }
</script>

<!-- Email Excel Report Modal & Scripts -->
<?php require_once 'email_modal.inc.php'; ?>
<script>
function triggerNursingEmailModal() {
    const fromVal   = document.getElementById('from_date') ? document.getElementById('from_date').value : '<?= $from_date ?>';
    const toVal     = document.getElementById('to_date') ? document.getElementById('to_date').value : '<?= $to_date ?>';
    const searchVal = document.getElementById('filter_search') ? document.getElementById('filter_search').value : '<?= $search_query ?>';

    openEmailModal({
        reportType: 'nursing',
        reportTitle: 'Nursing IPD Billing & Incentive Report',
        fromDate: fromVal,
        toDate: toVal,
        search: searchVal,
        recordCount: <?= (int)$total_count ?>,
        totalAmount: <?= (float)$total_amt ?>
    });
}
</script>

</body>
</html>
