<?php
/**
 * send_report_email.php
 * Endpoint for generating and emailing reports (Nursing IPD Billing or Employee Records)
 * with attached Excel (.xls) or CSV (.csv) spreadsheets.
 * Returns JSON response for AJAX interaction.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=UTF-8');

session_start();
require_once 'config.php';
require_once 'Mailer.php';
date_default_timezone_set('Asia/Kolkata');

// Helper to return clean JSON
function json_resp(bool $success, string $message, array $extra = []) {
    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message
    ], $extra));
    exit;
}

/* ── 1. Session Guard ── */
if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    json_resp(false, 'Your session has expired. Please log in again.');
}
if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time']) > SESSION_TIMEOUT) {
    session_unset();
    session_destroy();
    json_resp(false, 'Your session has timed out. Please log in again.');
}
$_SESSION['login_time'] = time();

$loggedUser = $_SESSION['username'] ?? 'User';

/* ── 2. Collect Inputs ── */
$report_type  = trim($_POST['report_type'] ?? 'nursing');
$from_date    = trim($_POST['from_date']   ?? '');
$to_date      = trim($_POST['to_date']     ?? '');
$format       = strtolower(trim($_POST['format'] ?? 'xls'));
$to_email     = trim($_POST['to_email']    ?? '');
$cc_email     = trim($_POST['cc_email']    ?? '');
$subject      = trim($_POST['subject']     ?? '');
$custom_notes = trim($_POST['custom_notes'] ?? '');
$search       = trim($_POST['search']      ?? '');
$dept         = trim($_POST['department']  ?? '');

// Optional custom SMTP settings from dialog
$customConfig = [];
if (!empty($_POST['driver'])) {
    $customConfig['driver'] = trim($_POST['driver']);
}
if (!empty($_POST['smtp_host'])) {
    $customConfig['smtp_host'] = trim($_POST['smtp_host']);
}
if (!empty($_POST['smtp_port'])) {
    $customConfig['smtp_port'] = (int)$_POST['smtp_port'];
}
if (isset($_POST['smtp_secure'])) {
    $customConfig['smtp_secure'] = trim($_POST['smtp_secure']);
}
if (!empty($_POST['smtp_username'])) {
    $customConfig['smtp_username'] = trim($_POST['smtp_username']);
}
if (!empty($_POST['smtp_password'])) {
    $customConfig['smtp_password'] = $_POST['smtp_password'];
}
if (!empty($_POST['from_email'])) {
    $customConfig['from_email'] = trim($_POST['from_email']);
}
if (!empty($_POST['from_name'])) {
    $customConfig['from_name'] = trim($_POST['from_name']);
}

// Validate Recipient Email
if (empty($to_email)) {
    json_resp(false, 'Recipient email address is required.');
}
$toAddresses = Mailer::parseAddresses($to_email);
if (empty($toAddresses)) {
    json_resp(false, 'Please enter a valid recipient email address (e.g. name@hospital.com).');
}

/* ── 3. Database Connection ── */
$conn = @oci_connect(DB_USERNAME, DB_PASSWORD, DB_TNS);
if (!$conn) {
    $e = oci_error();
    error_log('send_report_email DB Connect Error: ' . ($e['message'] ?? ''));
    json_resp(false, 'Database connection error: Unable to connect to Oracle database. Please try again.');
}

/* ── 4. Query Data & Generate Spreadsheet ── */
$fileContent = '';
$filename    = '';
$mimeType    = ($format === 'csv') ? 'text/csv' : 'application/vnd.ms-excel';
$ext         = ($format === 'csv') ? 'csv' : 'xls';

$reportTitle = '';
$periodTitle = '';
$recordCount = 0;
$totalPayable = 0;
$previewRowsHtml = '';

if ($report_type === 'nursing') {
    $default_from = '2026-01-01';
    $default_to   = '2026-09-30';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from_date)) {
        $from_date = $default_from;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to_date)) {
        $to_date = $default_to;
    }
    if ($from_date > $to_date) {
        $tmp = $from_date;
        $from_date = $to_date;
        $to_date = $tmp;
    }

    $reportTitle = 'NLC GH Died Recovery Report';
    $periodTitle = "From {$from_date} To {$to_date}";
    $filename    = "Nursing_Report_{$from_date}_to_{$to_date}_" . date('Ymd_His') . ".{$ext}";

    $sql = "
        SELECT 
            '400' || B.ID_NO_NAME AS PERNR,
            '5107' AS LGART,
            TO_CHAR(TRUNC(LAST_DAY(ADD_MONTHS(SYSDATE, -1))) + 1, 'DD-MM-YYYY HH24:MI:SS') AS BEGDA,
            ROUND(SUM(A.PAYBLE_AMOUNT)) AS PAYBLE_AMOUNT,
            '' AS ANZHL,
            '' AS ZEINH,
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
    if (!$stmt) {
        $e = oci_error($conn);
        oci_close($conn);
        json_resp(false, 'Database query preparation failed: ' . ($e['message'] ?? ''));
    }

    oci_bind_by_name($stmt, ':from_date', $from_date);
    oci_bind_by_name($stmt, ':to_date', $to_date);

    $exec = @oci_execute($stmt);
    if (!$exec) {
        $e = oci_error($stmt);
        oci_free_statement($stmt);
        oci_close($conn);
        json_resp(false, 'Database query execution failed: ' . ($e['message'] ?? ''));
    }

    $rows = [];
    while ($r = oci_fetch_assoc($stmt)) {
        $rows[] = $r;
    }
    oci_free_statement($stmt);
    oci_close($conn);

    // Apply search filter if supplied
    if ($search !== '') {
        $search_lower = strtolower($search);
        $filtered = [];
        foreach ($rows as $r) {
            $haystack = strtolower(($r['PERNR'] ?? '') . ' ' . ($r['LGART'] ?? '') . ' ' . ($r['BEGDA'] ?? '') . ' ' . ($r['PAYBLE_AMOUNT'] ?? ''));
            if (strpos($haystack, $search_lower) !== false) {
                $filtered[] = $r;
            }
        }
        $rows = $filtered;
    }

    $recordCount = count($rows);
    foreach ($rows as $r) {
        $totalPayable += (float)($r['PAYBLE_AMOUNT'] ?? 0);
    }

    // Generate File Content
    if ($format === 'csv') {
        $fp = fopen('php://temp', 'r+');
        fwrite($fp, "\xEF\xBB\xBF"); // UTF-8 BOM
        fputcsv($fp, ['PERNR', 'LGART', 'BEGDA', 'PAYBLE_AMOUNT', 'ANZHL', 'ZEINH', 'ZUORD']);
        foreach ($rows as $r) {
            fputcsv($fp, [
                $r['PERNR'],
                $r['LGART'],
                $r['BEGDA'],
                $r['PAYBLE_AMOUNT'],
                $r['ANZHL'] ?? '',
                $r['ZEINH'] ?? '',
                $r['ZUORD'] ?? ''
            ]);
        }
        rewind($fp);
        $fileContent = stream_get_contents($fp);
        fclose($fp);
    } else {
        // Genuine Excel (.xlsx) OpenXML format
        $headers = ['pernr', 'lgart', 'begda', 'betrg', 'anzhl', 'zuord'];
        $tempXlsx = tempnam(sys_get_temp_dir(), 'mail_xlsx_');
        $zip = new ZipArchive();
        if ($zip->open($tempXlsx, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Nursing_Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="1"><fill><patternFill patternType="none"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>');

            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1">';
            $colLetters = ['A','B','C','D','E','F'];
            foreach ($headers as $cIdx => $h) {
                $xml .= '<c r="' . $colLetters[$cIdx] . '1" s="1" t="inlineStr"><is><t>' . htmlspecialchars($h, ENT_XML1, 'UTF-8') . '</t></is></c>';
            }
            $xml .= '</row>';

            $rowNum = 2;
            foreach ($rows as $r) {
                $xml .= '<row r="' . $rowNum . '">';
                $cells = [
                    (string)($r['PERNR'] ?? ''),
                    (string)($r['LGART'] ?? ''),
                    (string)($r['BEGDA'] ?? ''),
                    (float)($r['PAYBLE_AMOUNT'] ?? 0),
                    (string)($r['ANZHL'] ?? ''),
                    (string)($r['ZUORD'] ?? '')
                ];
                foreach ($cells as $cIdx => $val) {
                    $colRef = $colLetters[$cIdx] . $rowNum;
                    if ($cIdx === 3 && is_numeric($val)) {
                        $xml .= '<c r="' . $colRef . '"><v>' . $val . '</v></c>';
                    } else {
                        $xml .= '<c r="' . $colRef . '" t="inlineStr"><is><t>' . htmlspecialchars((string)$val, ENT_XML1, 'UTF-8') . '</t></is></c>';
                    }
                }
                $xml .= '</row>';
                $rowNum++;
            }
            $xml .= '</sheetData></worksheet>';
            $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
            $zip->close();

            $fileContent = file_get_contents($tempXlsx);
            @unlink($tempXlsx);
            $ext = 'xlsx';
            $mimeType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            $filename = "Nursing_Report_{$from_date}_to_{$to_date}_" . date('Ymd_His') . ".xlsx";
        }
    }

    // Build top rows preview for email body (first 5 rows)
    $previewRowsHtml = '';
    $previewLimit = min(5, count($rows));
    for ($i = 0; $i < $previewLimit; $i++) {
        $r = $rows[$i];
        $previewRowsHtml .= '<tr>';
        $previewRowsHtml .= '<td style="padding: 6px 10px; border: 1px solid #cbd5e1; font-family: monospace;">' . htmlspecialchars($r['PERNR'] ?? '') . '</td>';
        $previewRowsHtml .= '<td style="padding: 6px 10px; border: 1px solid #cbd5e1; text-align: center;">' . htmlspecialchars($r['LGART'] ?? '') . '</td>';
        $previewRowsHtml .= '<td style="padding: 6px 10px; border: 1px solid #cbd5e1; text-align: center;">' . htmlspecialchars(substr($r['BEGDA'] ?? '', 0, 10)) . '</td>';
        $previewRowsHtml .= '<td style="padding: 6px 10px; border: 1px solid #cbd5e1; text-align: right; font-weight: 600;">₹' . number_format((float)($r['PAYBLE_AMOUNT'] ?? 0)) . '</td>';
        $previewRowsHtml .= '</tr>';
    }

} else {
    // Employee Report
    $reportTitle = 'Employee Records Report';
    $date_col = 'DATE_OF_JOINING';

    $sql = "
        SELECT
            EMP_ID, FULL_NAME, AGE,
            TO_CHAR(DATE_OF_BIRTH, 'YYYY-MM-DD') AS DOB,
            GENDER, DESIGNATION, DEPARTMENT,
            TO_CHAR(DATE_OF_JOINING, 'YYYY-MM-DD') AS DATE_OF_JOINING,
            EMP_TYPE, WORK_LOCATION, SALARY, EMAIL, PHONE, ADDRESS,
            VERIFIED_BY, TO_CHAR(CREATED_AT, 'YYYY-MM-DD HH24:MI:SS') AS CREATED_AT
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
        )";
    }
    $sql .= " ORDER BY $date_col DESC, EMP_ID ASC";

    $stmt = oci_parse($conn, $sql);
    if ($stmt) {
        if ($from_date !== '') { oci_bind_by_name($stmt, ':from_date', $from_date); }
        if ($to_date !== '')   { oci_bind_by_name($stmt, ':to_date',   $to_date); }
        if ($dept !== '' && strtolower($dept) !== 'all') { oci_bind_by_name($stmt, ':dept', $dept); }
        if ($search !== '') {
            $slike = '%' . $search . '%';
            oci_bind_by_name($stmt, ':search_like', $slike);
        }
        oci_execute($stmt);
        $rows = [];
        while ($r = oci_fetch_assoc($stmt)) {
            $rows[] = $r;
        }
        oci_free_statement($stmt);
    }
    oci_close($conn);

    $recordCount = count($rows);
    $periodTitle = ($from_date && $to_date) ? "{$from_date} to {$to_date}" : "All Records";
    $filename = "Employees_Report_" . date('Ymd_His') . ".{$ext}";

    // Generate CSV or Excel
    if ($format === 'csv') {
        $fp = fopen('php://temp', 'r+');
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, ['#', 'EMP ID', 'Name', 'Department', 'Designation', 'DOJ', 'Salary', 'Email', 'Phone']);
        $idx = 1;
        foreach ($rows as $r) {
            fputcsv($fp, [
                $idx++,
                $r['EMP_ID'] ?? '',
                $r['FULL_NAME'] ?? '',
                $r['DEPARTMENT'] ?? '',
                $r['DESIGNATION'] ?? '',
                $r['DATE_OF_JOINING'] ?? '',
                $r['SALARY'] ?? '',
                $r['EMAIL'] ?? '',
                $r['PHONE'] ?? ''
            ]);
        }
        rewind($fp);
        $fileContent = stream_get_contents($fp);
        fclose($fp);
    } else {
        ob_start();
        echo "\xEF\xBB\xBF";
        ?>
<html><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"></head><body>
<table border="1" cellpadding="5" cellspacing="0" style="border-collapse:collapse;">
  <tr style="background:#2563eb; color:#fff;">
    <th>#</th><th>EMP ID</th><th>Name</th><th>Department</th><th>Designation</th><th>DOJ</th><th>Salary</th><th>Email</th><th>Phone</th>
  </tr>
  <?php foreach ($rows as $i => $r): ?>
  <tr>
    <td><?= $i + 1 ?></td>
    <td style="mso-number-format:'\@';"><?= htmlspecialchars($r['EMP_ID'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['FULL_NAME'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['DEPARTMENT'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['DESIGNATION'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['DATE_OF_JOINING'] ?? '') ?></td>
    <td style="mso-number-format:'\#\,\#\#0.00';"><?= htmlspecialchars($r['SALARY'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['EMAIL'] ?? '') ?></td>
    <td style="mso-number-format:'\@';"><?= htmlspecialchars($r['PHONE'] ?? '') ?></td>
  </tr>
  <?php endforeach; ?>
</table>
</body></html>
        <?php
        $fileContent = ob_get_clean();
    }

    $previewRowsHtml = '';
    $previewLimit = min(5, count($rows));
    for ($i = 0; $i < $previewLimit; $i++) {
        $r = $rows[$i];
        $previewRowsHtml .= '<tr>';
        $previewRowsHtml .= '<td style="padding: 6px 10px; border: 1px solid #cbd5e1; font-family: monospace;">' . htmlspecialchars($r['EMP_ID'] ?? '') . '</td>';
        $previewRowsHtml .= '<td style="padding: 6px 10px; border: 1px solid #cbd5e1; font-weight: 600;">' . htmlspecialchars($r['FULL_NAME'] ?? '') . '</td>';
        $previewRowsHtml .= '<td style="padding: 6px 10px; border: 1px solid #cbd5e1;">' . htmlspecialchars($r['DEPARTMENT'] ?? '') . '</td>';
        $previewRowsHtml .= '<td style="padding: 6px 10px; border: 1px solid #cbd5e1; text-align: center;">' . htmlspecialchars($r['DATE_OF_JOINING'] ?? '') . '</td>';
        $previewRowsHtml .= '</tr>';
    }
}

/* ── 5. Prepare Email Subject & Body ── */
if (empty($subject)) {
    $subject = "{$reportTitle} [{$periodTitle}]";
}

$fileSizeKb = round(strlen($fileContent) / 1024, 1);

// HTML Email Template
$htmlBody = '
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
  body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; line-height: 1.5; color: #1e293b; background-color: #f1f5f9; margin: 0; padding: 20px; }
  .email-container { max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 4px 12px rgba(0,0,0,0.06); }
  .email-header { background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%); color: #ffffff; padding: 24px 28px; text-align: left; }
  .email-header h1 { margin: 0; font-size: 20px; font-weight: 700; letter-spacing: -0.3px; }
  .email-header p { margin: 6px 0 0 0; font-size: 13px; opacity: 0.9; }
  .email-body { padding: 24px 28px; }
  .meta-grid { display: table; width: 100%; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0; margin: 18px 0; }
  .meta-row { display: table-row; }
  .meta-cell-label { display: table-cell; padding: 10px 14px; font-size: 12.5px; font-weight: 600; color: #64748b; border-bottom: 1px solid #e2e8f0; width: 35%; }
  .meta-cell-val { display: table-cell; padding: 10px 14px; font-size: 13px; color: #0f172a; font-weight: 600; border-bottom: 1px solid #e2e8f0; }
  .custom-note { background: #eff6ff; border-left: 4px solid #2563eb; padding: 12px 16px; border-radius: 0 8px 8px 0; margin: 18px 0; font-size: 13.5px; color: #1e3a8a; }
  .att-box { background: #f0fdf4; border: 1.5px solid #86efac; border-radius: 8px; padding: 14px 18px; margin: 20px 0; display: flex; align-items: center; }
  .att-icon { font-size: 24px; margin-right: 12px; }
  .att-title { font-size: 13.5px; font-weight: 700; color: #166534; margin: 0; }
  .att-meta { font-size: 12px; color: #15803d; margin: 2px 0 0 0; }
  .preview-table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 12px; }
  .preview-table th { background: #1e3a8a; color: #fff; padding: 6px 10px; text-align: left; font-size: 11.5px; }
  .email-footer { background: #f8fafc; padding: 16px 28px; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b; text-align: center; }
</style>
</head>
<body>
<div class="email-container">
  <div class="email-header">
    <h1>🏥 ' . htmlspecialchars($reportTitle) . '</h1>
    <p>Automated Hospital Management System Report Export</p>
  </div>
  <div class="email-body">
    <p style="font-size: 14.5px; margin-top: 0;">Hello,</p>
    <p style="font-size: 13.5px; color: #334155;">
      Please find attached the generated <strong>' . htmlspecialchars($reportTitle) . '</strong> spreadsheet matching the requested filter parameters.
    </p>';

if (!empty($custom_notes)) {
    $htmlBody .= '
    <div class="custom-note">
      <strong>Notes from Sender:</strong><br>
      ' . nl2br(htmlspecialchars($custom_notes)) . '
    </div>';
}

$htmlBody .= '
    <div class="meta-grid">
      <div class="meta-row">
        <div class="meta-cell-label">Report Period</div>
        <div class="meta-cell-val">' . htmlspecialchars($periodTitle) . '</div>
      </div>
      <div class="meta-row">
        <div class="meta-cell-label">Total Records</div>
        <div class="meta-cell-val">' . number_format($recordCount) . ' row(s)</div>
      </div>';

if ($report_type === 'nursing') {
    $htmlBody .= '
      <div class="meta-row">
        <div class="meta-cell-label">Total Payable Amount</div>
        <div class="meta-cell-val" style="color: #15803d;">₹' . number_format($totalPayable) . '</div>
      </div>
      <div class="meta-row">
        <div class="meta-cell-label">Wage Type</div>
        <div class="meta-cell-val">5107</div>
      </div>';
}

$htmlBody .= '
      <div class="meta-row">
        <div class="meta-cell-label">Generated By</div>
        <div class="meta-cell-val">' . htmlspecialchars($loggedUser) . '</div>
      </div>
      <div class="meta-row" style="border-bottom: none;">
        <div class="meta-cell-label" style="border-bottom: none;">Generated On</div>
        <div class="meta-cell-val" style="border-bottom: none;">' . date('d-M-Y h:i:s A') . ' (IST)</div>
      </div>
    </div>';

if (!empty($previewRowsHtml)) {
    $htmlBody .= '
    <div style="margin-top: 20px;">
      <div style="font-size: 13px; font-weight: 700; color: #1e293b; margin-bottom: 6px;">Sample Preview (Top ' . $previewLimit . ' Records):</div>
      <table class="preview-table">
        <thead>
          <tr>';
    if ($report_type === 'nursing') {
        $htmlBody .= '<th>PERNR</th><th style="text-align:center;">LGART</th><th style="text-align:center;">BEGDA</th><th style="text-align:right;">PAYBLE_AMOUNT</th>';
    } else {
        $htmlBody .= '<th>EMP ID</th><th>Name</th><th>Department</th><th style="text-align:center;">DOJ</th>';
    }
    $htmlBody .= '
          </tr>
        </thead>
        <tbody>' . $previewRowsHtml . '</tbody>
      </table>
      <div style="font-size: 11.5px; color: #64748b; margin-top: 4px; font-style: italic;">
        * For the complete data set of ' . number_format($recordCount) . ' records, please open the attached spreadsheet file.
      </div>
    </div>';
}

$htmlBody .= '
    <div class="att-box">
      <div class="att-icon">📊</div>
      <div>
        <div class="att-title">📎 Attached: ' . htmlspecialchars($filename) . '</div>
        <div class="att-meta">Format: ' . strtoupper($ext) . ' Spreadsheet &bull; Size: ' . $fileSizeKb . ' KB &bull; ' . number_format($recordCount) . ' Records</div>
      </div>
    </div>
  </div>
  <div class="email-footer">
    This email was automatically generated and sent from Hospital Administration Portal by ' . htmlspecialchars($loggedUser) . '.<br>
    Confidentiality Notice: This report contains sensitive hospital and payroll records intended solely for authorized personnel.
  </div>
</div>
</body>
</html>';

/* ── 6. Send Email with Attachment ── */
$attachments = [
    [
        'name'    => $filename,
        'content' => $fileContent,
        'type'    => $mimeType
    ]
];

$result = Mailer::send(
    $toAddresses,
    $subject,
    $htmlBody,
    '',
    $attachments,
    $cc_email,
    $customConfig
);

if ($result['success']) {
    json_resp(true, "Report spreadsheet ({$filename}) successfully emailed to " . implode(', ', $toAddresses) . "!", [
        'filename'     => $filename,
        'filesize_kb'  => $fileSizeKb,
        'record_count' => $recordCount,
        'total_amount' => $totalPayable,
        'recipients'   => $toAddresses,
        'mode'         => $result['mode'] ?? 'smtp',
        'details'      => $result['message'] ?? ''
    ]);
} else {
    json_resp(false, $result['message'], [
        'need_credentials' => $result['need_credentials'] ?? false
    ]);
}
