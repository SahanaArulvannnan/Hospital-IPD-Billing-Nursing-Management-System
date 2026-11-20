<?php
/**
 * export_excel.php
 * Generates and downloads an Excel (.xls) or CSV spreadsheet of employees
 * filtered by a specified date range (From Date to To Date).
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

/* ── Collect & Validate Filter Inputs ── */
$from_date = trim($_GET['from_date'] ?? $_POST['from_date'] ?? '');
$to_date   = trim($_GET['to_date']   ?? $_POST['to_date']   ?? '');
$dept      = trim($_GET['department'] ?? $_POST['department'] ?? '');
$search    = trim($_GET['search'] ?? $_POST['search'] ?? '');
$format    = strtolower(trim($_GET['format'] ?? $_POST['format'] ?? 'xls'));

// Validate date formats if provided (YYYY-MM-DD)
$valid_from = false;
$valid_to   = false;

if ($from_date !== '') {
    $d = DateTime::createFromFormat('Y-m-d', $from_date);
    if ($d && $d->format('Y-m-d') === $from_date) {
        $valid_from = true;
    } else {
        $from_date = '';
    }
}

if ($to_date !== '') {
    $d = DateTime::createFromFormat('Y-m-d', $to_date);
    if ($d && $d->format('Y-m-d') === $to_date) {
        $valid_to = true;
    } else {
        $to_date = '';
    }
}

// Ensure correct chronological ordering if both dates supplied
if ($valid_from && $valid_to && $from_date > $to_date) {
    $temp = $from_date;
    $from_date = $to_date;
    $to_date = $temp;
}

// Period is strictly based on Date of Joining
$date_col   = 'DATE_OF_JOINING';
$date_label = 'Date of Joining (DOJ)';

/* ── Database Connection ── */
$conn = @oci_connect(DB_USERNAME, DB_PASSWORD, DB_TNS);
if (!$conn) {
    $e = oci_error();
    error_log('Export DB connect error: ' . ($e['message'] ?? 'unknown'));
    die('Database connection error. Please try again later.');
}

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

/* ── Build Dynamic Query ── */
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
if ($dept !== '' && strtolower($dept) !== 'all') {
    $sql .= " AND DEPARTMENT = :dept";
}
if ($search !== '') {
    $sql .= " AND (
        UPPER(EMP_ID) LIKE UPPER(:search_like)
        OR UPPER(FULL_NAME) LIKE UPPER(:search_like)
        OR UPPER(DESIGNATION) LIKE UPPER(:search_like)
        OR UPPER(DEPARTMENT) LIKE UPPER(:search_like)
        OR UPPER(EMAIL) LIKE UPPER(:search_like)
        OR UPPER(PHONE) LIKE UPPER(:search_like)
        OR UPPER(WORK_LOCATION) LIKE UPPER(:search_like)
    )";
}

$sql .= " ORDER BY $date_col DESC, EMP_ID ASC";

$stmt = oci_parse($conn, $sql);
if (!$stmt) {
    $e = oci_error($conn);
    error_log('Export OCI parse error: ' . ($e['message'] ?? ''));
    oci_close($conn);
    die('Failed to query database. Please try again.');
}

// Bind variables
if ($from_date !== '') {
    oci_bind_by_name($stmt, ':from_date', $from_date);
}
if ($to_date !== '') {
    oci_bind_by_name($stmt, ':to_date', $to_date);
}
if ($dept !== '' && strtolower($dept) !== 'all') {
    oci_bind_by_name($stmt, ':dept', $dept);
}
if ($search !== '') {
    $search_like = '%' . $search . '%';
    oci_bind_by_name($stmt, ':search_like', $search_like);
}

$exec = @oci_execute($stmt);
if (!$exec) {
    $e = oci_error($stmt);
    error_log('Export OCI execute error: ' . ($e['message'] ?? ''));
    oci_free_statement($stmt);
    oci_close($conn);
    die('Failed to execute query. Please try again.');
}

// Fetch all rows
$employees = [];
while ($row = oci_fetch_assoc($stmt)) {
    $employees[] = $row;
}
oci_free_statement($stmt);
oci_close($conn);

/* ── Prepare Filename & Period Description ── */
$period_desc = '';
if ($from_date !== '' && $to_date !== '') {
    $period_desc = "{$from_date}_to_{$to_date}";
    $period_title = "From {$from_date} To {$to_date}";
} elseif ($from_date !== '') {
    $period_desc = "from_{$from_date}";
    $period_title = "From {$from_date} onwards";
} elseif ($to_date !== '') {
    $period_desc = "up_to_{$to_date}";
    $period_title = "Up to {$to_date}";
} else {
    $period_desc = "all_records";
    $period_title = "All Time";
}

$clean_filename = "Employees_DOJ_{$period_desc}_" . date('Ymd_His');

/* ── EXPORT CSV ── */
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $clean_filename . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    // UTF-8 BOM so Excel opens accents and symbols cleanly
    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');

    // Title / Metadata rows
    fputcsv($out, ['EMPLOYEE RECORD REPORT']);
    fputcsv($out, ['Filter Criterion:', $date_label]);
    fputcsv($out, ['Period:', $period_title]);
    if ($dept !== '' && strtolower($dept) !== 'all') {
        fputcsv($out, ['Department:', $dept]);
    }
    if ($search !== '') {
        fputcsv($out, ['Search Keyword:', $search]);
    }
    fputcsv($out, ['Generated By:', $_SESSION['username']]);
    fputcsv($out, ['Generated At:', date('d-m-Y h:i:s A')]);
    fputcsv($out, ['Total Records:', count($employees)]);
    fputcsv($out, []); // Blank separator

    // Table Column Headers
    fputcsv($out, [
        '#',
        'Employee ID',
        'Full Name',
        'Age',
        'Date of Birth',
        'Gender',
        'Designation',
        'Department',
        'Date of Joining',
        'Employment Type',
        'Work Location',
        'Salary',
        'Email Address',
        'Phone Number',
        'Residential Address',
        'Emergency Contact',
        'Emergency Phone',
        'Verified By',
        'Created At'
    ]);

    $idx = 1;
    foreach ($employees as $emp) {
        fputcsv($out, [
            $idx++,
            $emp['EMP_ID'],
            $emp['FULL_NAME'],
            $emp['AGE'],
            $emp['DOB'],
            $emp['GENDER'],
            $emp['DESIGNATION'],
            $emp['DEPARTMENT'],
            $emp['DATE_OF_JOINING'],
            $emp['EMP_TYPE'],
            $emp['WORK_LOCATION'] ?? '',
            $emp['SALARY'] !== null ? number_format((float)$emp['SALARY'], 2, '.', '') : '',
            $emp['EMAIL'],
            $emp['PHONE'],
            $emp['ADDRESS'] ?? '',
            $emp['EMERGENCY_CONTACT'] ?? '',
            $emp['EMERGENCY_PHONE'] ?? '',
            $emp['VERIFIED_BY'] ?? '',
            $emp['CREATED_AT'] ?? ''
        ]);
    }

    fclose($out);
    exit;
}

/* ── EXPORT EXCEL (.xls) ── */
// HTML Table format with Excel MIME type and native styling
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $clean_filename . '.xls"');
header('Pragma: no-cache');
header('Expires: 0');
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');

// UTF-8 BOM
echo "\xEF\xBB\xBF";
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:x="urn:schemas-microsoft-com:office:excel"
      xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<!--[if gte mso 9]>
<xml>
 <x:ExcelWorkbook>
  <x:ExcelWorksheets>
   <x:ExcelWorksheet>
    <x:Name>Employees</x:Name>
    <x:WorksheetOptions>
     <x:DisplayGridlines/>
     <x:Selected/>
    </x:WorksheetOptions>
   </x:ExcelWorksheet>
  </x:ExcelWorksheets>
 </x:ExcelWorkbook>
</xml>
<![endif]-->
<style>
  body {
    font-family: Calibri, 'Segoe UI', Arial, sans-serif;
    font-size: 11pt;
    color: #1e293b;
  }
  .title-table {
    margin-bottom: 20px;
    border-collapse: collapse;
  }
  .report-title {
    font-size: 18pt;
    font-weight: bold;
    color: #1e3a8a;
    padding: 8px 0;
  }
  .meta-label {
    font-weight: bold;
    color: #475569;
    background-color: #f1f5f9;
    padding: 5px 10px;
    border: 1px solid #cbd5e1;
  }
  .meta-val {
    color: #0f172a;
    padding: 5px 10px;
    border: 1px solid #cbd5e1;
  }
  table.data-table {
    border-collapse: collapse;
    width: 100%;
    margin-top: 15px;
  }
  table.data-table th {
    background-color: #2563eb;
    color: #ffffff;
    font-weight: bold;
    font-size: 11pt;
    text-align: left;
    padding: 10px 12px;
    border: 1px solid #1d4ed8;
    white-space: nowrap;
  }
  table.data-table td {
    padding: 8px 12px;
    border: 1px solid #cbd5e1;
    font-size: 10.5pt;
    vertical-align: middle;
  }
  .row-even {
    background-color: #f8fafc;
  }
  .row-odd {
    background-color: #ffffff;
  }
  .text-cell {
    mso-number-format: "\@";
  }
  .num-cell {
    mso-number-format: "\#\,\#\#0\.00";
    text-align: right;
  }
  .int-cell {
    mso-number-format: "0";
    text-align: center;
  }
  .date-cell {
    mso-number-format: "yyyy-mm-dd";
    text-align: center;
  }
  .badge-id {
    font-weight: bold;
    color: #1e40af;
    mso-number-format: "\@";
  }
</style>
</head>
<body>

<table class="title-table">
  <tr>
    <td colspan="6" class="report-title">EMPLOYEE VERIFICATION REPORT</td>
  </tr>
  <tr>
    <td class="meta-label">Filter Field:</td>
    <td class="meta-val" colspan="2"><?= htmlspecialchars($date_label, ENT_QUOTES, 'UTF-8') ?></td>
    <td class="meta-label">Period:</td>
    <td class="meta-val" colspan="2"><?= htmlspecialchars($period_title, ENT_QUOTES, 'UTF-8') ?></td>
  </tr>
  <tr>
    <td class="meta-label">Total Records:</td>
    <td class="meta-val" colspan="2"><?= count($employees) ?> employee(s)</td>
    <td class="meta-label">Generated On:</td>
    <td class="meta-val text-cell" colspan="2"><?= date('d-m-Y h:i:s A') ?></td>
  </tr>
  <tr>
    <td class="meta-label">Exported By:</td>
    <td class="meta-val" colspan="2"><?= htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8') ?></td>
    <td class="meta-label">Department:</td>
    <td class="meta-val" colspan="2"><?= ($dept !== '' && strtolower($dept) !== 'all') ? htmlspecialchars($dept, ENT_QUOTES, 'UTF-8') : 'All Departments' ?></td>
  </tr>
  <?php if ($search !== ''): ?>
  <tr>
    <td class="meta-label">Search Keyword:</td>
    <td class="meta-val" colspan="5"><?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?></td>
  </tr>
  <?php endif; ?>
</table>

<table class="data-table">
  <thead>
    <tr>
      <th style="width: 45px; text-align: center;">#</th>
      <th>Employee ID</th>
      <th>Full Name</th>
      <th style="text-align: center;">Age</th>
      <th style="text-align: center;">DOB</th>
      <th>Gender</th>
      <th>Designation</th>
      <th>Department</th>
      <th style="text-align: center;">Date of Joining</th>
      <th>Employment Type</th>
      <th>Work Location</th>
      <th style="text-align: right;">Salary (INR)</th>
      <th>Email Address</th>
      <th>Phone Number</th>
      <th>Residential Address</th>
      <th>Emergency Contact</th>
      <th>Emergency Phone</th>
      <th>Verified By</th>
      <th style="text-align: center;">Created At</th>
    </tr>
  </thead>
  <tbody>
    <?php if (empty($employees)): ?>
    <tr>
      <td colspan="19" style="text-align:center; padding: 25px; color: #64748b; font-style: italic;">
        No employee records found matching the specified date range (<?= htmlspecialchars($period_title, ENT_QUOTES, 'UTF-8') ?>).
      </td>
    </tr>
    <?php else: ?>
      <?php $i = 1; foreach ($employees as $emp): $rowClass = ($i % 2 === 0) ? 'row-even' : 'row-odd'; ?>
      <tr class="<?= $rowClass ?>">
        <td class="int-cell"><?= $i++ ?></td>
        <td class="badge-id"><?= htmlspecialchars($emp['EMP_ID'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td style="font-weight:600;"><?= htmlspecialchars($emp['FULL_NAME'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td class="int-cell"><?= htmlspecialchars((string)($emp['AGE'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
        <td class="date-cell"><?= htmlspecialchars($emp['DOB'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($emp['GENDER'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($emp['DESIGNATION'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($emp['DEPARTMENT'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td class="date-cell"><?= htmlspecialchars($emp['DATE_OF_JOINING'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($emp['EMP_TYPE'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($emp['WORK_LOCATION'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td class="num-cell"><?= ($emp['SALARY'] !== null && $emp['SALARY'] !== '') ? number_format((float)$emp['SALARY'], 2) : '' ?></td>
        <td class="text-cell"><?= htmlspecialchars($emp['EMAIL'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td class="text-cell"><?= htmlspecialchars($emp['PHONE'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td class="text-cell"><?= htmlspecialchars($emp['ADDRESS'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($emp['EMERGENCY_CONTACT'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td class="text-cell"><?= htmlspecialchars($emp['EMERGENCY_PHONE'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($emp['VERIFIED_BY'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
        <td class="date-cell"><?= htmlspecialchars($emp['CREATED_AT'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
      </tr>
      <?php endforeach; ?>
    <?php endif; ?>
  </tbody>
</table>

</body>
</html>
