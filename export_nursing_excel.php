<?php
/**
 * export_nursing_excel.php
 * Generates and downloads an Excel (.xls) or CSV spreadsheet of the Nursing IPD Billing records
 * based on the query:
 *   SELECT '400'||b.ID_NO_NAME AS pernr, '5107' as lgart, TRUNC(LAST_DAY(ADD_MONTHS(SYSDATE,-1)))+1 as begda,
 *          round(sum(A.PAYBLE_AMOUNT)) as PAYBLE_AMOUNT,'' as anzhl,'' as zeinh,'' as zuord
 *   FROM NGES_HIS_IPD_BILL_ITEM A, NGES_HIS_PERSON B 
 *   WHERE trunc(A.BILL_DATE) BETWEEN to_date(:from_date,'YYYY-MM-DD') AND TO_DATE(:to_date,'YYYY-MM-DD')
 *     AND LOWER(A.HEADER) = 'nursing'
 *     AND B.PID = A.PID
 *     AND B.ID_TYPE = '10'
 *     AND B.ID_NO_NAME IS NOT NULL
 *   GROUP BY B.ID_NO_NAME ORDER BY B.ID_NO_NAME ASC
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
$default_from = '2026-01-01';
$default_to   = '2026-09-30';

$from_date = trim($_GET['from_date'] ?? $_POST['from_date'] ?? $default_from);
$to_date   = trim($_GET['to_date']   ?? $_POST['to_date']   ?? $default_to);
$format    = strtolower(trim($_GET['format'] ?? $_POST['format'] ?? 'xlsx'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from_date)) {
    $from_date = $default_from;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to_date)) {
    $to_date = $default_to;
}

// Ensure chronological order
if ($from_date > $to_date) {
    $temp = $from_date;
    $from_date = $to_date;
    $to_date = $temp;
}

/* ── Database Connection ── */
$conn = @oci_connect(DB_USERNAME, DB_PASSWORD, DB_TNS);
if (!$conn) {
    $e = oci_error();
    error_log('Nursing Export DB Connect Error: ' . ($e['message'] ?? 'unknown'));
    die('Database connection error. Please try again.');
}

/* ── Execute SQL Query ── */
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
if (!$stmt) {
    $e = oci_error($conn);
    error_log('Nursing Export OCI Parse Error: ' . ($e['message'] ?? ''));
    oci_close($conn);
    die('Failed to query database.');
}

oci_bind_by_name($stmt, ':from_date', $from_date);
oci_bind_by_name($stmt, ':to_date', $to_date);

$exec = @oci_execute($stmt);
if (!$exec) {
    $e = oci_error($stmt);
    error_log('Nursing Export OCI Execute Error: ' . ($e['message'] ?? ''));
    oci_free_statement($stmt);
    oci_close($conn);
    die('Failed to execute query.');
}

$rows = [];
$total_amount = 0;
while ($row = oci_fetch_assoc($stmt)) {
    $rows[] = $row;
    $total_amount += (float)($row['BETRG'] ?? 0);
}
oci_free_statement($stmt);
oci_close($conn);

// Optional search filter
$search = trim($_GET['search'] ?? $_POST['search'] ?? '');
if ($search !== '') {
    $search_lower = strtolower($search);
    $filtered = [];
    $filtered_amt = 0;
    foreach ($rows as $r) {
        $haystack = strtolower(($r['PERNR'] ?? '') . ' ' . ($r['LGART'] ?? '') . ' ' . ($r['BEGDA'] ?? '') . ' ' . ($r['BETRG'] ?? ''));
        if (strpos($haystack, $search_lower) !== false) {
            $filtered[] = $r;
            $filtered_amt += (float)($r['BETRG'] ?? 0);
        }
    }
    $rows = $filtered;
    $total_amount = $filtered_amt;
}

$filename = "Nursing_Report_{$from_date}_to_{$to_date}_" . date('Ymd_His');

/* ── CSV EXPORT ── */
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    // UTF-8 BOM
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');

    // Column Headers in excel
    fputcsv($out, ['pernr', 'lgart', 'begda', 'betrg', 'anzhl', 'zuord']);

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['PERNR'],
            $r['LGART'],
            $r['BEGDA'],
            $r['BETRG'],
            $r['ANZHL'] ?? '',
            $r['ZUORD'] ?? ''
        ]);
    }

    fclose($out);
    exit;
}

/* ── EXCEL (.xlsx) EXPORT ── */
$headers = ['pernr', 'lgart', 'begda', 'betrg', 'anzhl', 'zuord'];
$dataRows = [];
foreach ($rows as $r) {
    $dataRows[] = [
        (string)($r['PERNR'] ?? ''),
        (string)($r['LGART'] ?? ''),
        (string)($r['BEGDA'] ?? ''),
        (float)($r['BETRG'] ?? 0),
        (string)($r['ANZHL'] ?? ''),
        (string)($r['ZUORD'] ?? '')
    ];
}

$tempFile = tempnam(sys_get_temp_dir(), 'nursing_xlsx_');
$zip = new ZipArchive();
if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
    // [Content_Types].xml
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
        '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
        '<Default Extension="xml" ContentType="application/xml"/>' .
        '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
        '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
        '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' .
        '</Types>');

    // _rels/.rels
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
        '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
        '</Relationships>');

    // xl/_rels/workbook.xml.rels
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
        '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
        '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' .
        '</Relationships>');

    // xl/workbook.xml
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
        '<sheets><sheet name="Nursing_Report" sheetId="1" r:id="rId1"/></sheets></workbook>');

    // xl/styles.xml
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
        '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
        '<fonts count="2">' .
        '<font><sz val="11"/><name val="Calibri"/></font>' .
        '<font><b/><sz val="11"/><name val="Calibri"/></font>' .
        '</fonts>' .
        '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>' .
        '<borders count="1"><border><left/><right/><top/><bottom/></border></borders>' .
        '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
        '<cellXfs count="2">' .
        '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' .
        '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>' .
        '</cellXfs>' .
        '</styleSheet>');

    // xl/worksheets/sheet1.xml
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . "\n";
    $xml .= '<sheetData>' . "\n";

    // Header row
    $xml .= '<row r="1">';
    $colLetters = ['A','B','C','D','E','F'];
    foreach ($headers as $colIdx => $h) {
        $xml .= '<c r="' . $colLetters[$colIdx] . '1" s="1" t="inlineStr"><is><t>' . htmlspecialchars($h, ENT_XML1, 'UTF-8') . '</t></is></c>';
    }
    $xml .= '</row>' . "\n";

    // Data rows
    $rowNum = 2;
    foreach ($dataRows as $r) {
        $xml .= '<row r="' . $rowNum . '">';
        foreach ($r as $cIdx => $val) {
            $colRef = $colLetters[$cIdx] . $rowNum;
            if ($cIdx === 3 && is_numeric($val)) {
                $xml .= '<c r="' . $colRef . '"><v>' . $val . '</v></c>';
            } else {
                $safeVal = htmlspecialchars((string)$val, ENT_XML1, 'UTF-8');
                $xml .= '<c r="' . $colRef . '" t="inlineStr"><is><t>' . $safeVal . '</t></is></c>';
            }
        }
        $xml .= '</row>' . "\n";
        $rowNum++;
    }

    $xml .= '</sheetData></worksheet>';
    $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
    $zip->close();

    // Send clean download headers
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Content-Length: ' . filesize($tempFile));
    header('Cache-Control: max-age=0');
    header('Pragma: public');

    readfile($tempFile);
    @unlink($tempFile);
    exit;
} else {
    // Fallback: CSV export if zip creation failed
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($dataRows as $r) {
        fputcsv($out, $r);
    }
    fclose($out);
    exit;
}
