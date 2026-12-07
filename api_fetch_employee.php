<?php
/**
 * api_fetch_employee.php
 * Fetches employee name and details from NGES_HIS_PERSON table.
 * Suffix 'E' is not mandatory; works for any suffix (W, F, M, S1, etc.) or numeric CPF.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=UTF-8');

session_start();
require_once __DIR__ . '/config.php';

// Session guard
if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error'   => 'Session expired. Please log in again.'
    ]);
    exit;
}

$emp_id_raw = trim($_GET['employee_id'] ?? $_POST['employee_id'] ?? $_GET['patient_id'] ?? $_POST['patient_id'] ?? '');

if ($emp_id_raw === '') {
    echo json_encode([
        'success' => false,
        'error'   => 'Please enter an Employee ID.'
    ]);
    exit;
}

$employee_id = strtoupper($emp_id_raw);

// Connect to Oracle
$conn = @oci_connect(DB_USERNAME, DB_PASSWORD, DB_TNS);
if (!$conn) {
    $e = oci_error();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Database connection failed: ' . ($e['message'] ?? 'Could not connect to Oracle.')
    ]);
    exit;
}

// Query NGES_HIS_PERSON
$sql = "
    SELECT 
        PID,
        REG_CATEG_IDNO,
        ID_NO_NAME,
        NAME_FIRST,
        NAME_MIDDLE,
        NAME_LAST,
        RELATION,
        CELLPHONE_1_NR,
        PHONE_1_NR
    FROM NGES_HIS_PERSON
    WHERE UPPER(TRIM(REG_CATEG_IDNO)) = :in1
       OR UPPER(TRIM(REG_CATEG_IDNO)) = :in2 || 'E'
       OR ID_NO_NAME = :in3
    ORDER BY 
        CASE 
            WHEN UPPER(TRIM(REG_CATEG_IDNO)) = :in1 THEN 1 
            WHEN REG_CATEG_IDNO LIKE '%E' THEN 2 
            WHEN RELATION IS NOT NULL AND TRIM(RELATION) IS NOT NULL THEN 3
            ELSE 4 
        END,
        ROWNUM
";

$stmt = oci_parse($conn, $sql);
if (!$stmt) {
    $e = oci_error($conn);
    oci_close($conn);
    echo json_encode([
        'success' => false,
        'error'   => 'Query error: ' . ($e['message'] ?? 'Unable to prepare query.')
    ]);
    exit;
}

oci_bind_by_name($stmt, ':in1', $employee_id);
oci_bind_by_name($stmt, ':in2', $employee_id);
oci_bind_by_name($stmt, ':in3', $employee_id);

$exec = @oci_execute($stmt);
if (!$exec) {
    $e = oci_error($stmt);
    oci_free_statement($stmt);
    oci_close($conn);
    echo json_encode([
        'success' => false,
        'error'   => 'Execution error: ' . ($e['message'] ?? 'Could not execute query.')
    ]);
    exit;
}

$row = oci_fetch_assoc($stmt);
oci_free_statement($stmt);
oci_close($conn);

if (!$row) {
    echo json_encode([
        'success'     => true,
        'found'       => false,
        'employee_id' => $employee_id,
        'patient_id'  => $employee_id,
        'message'     => "Employee ID '{$employee_id}' not found in NGES_HIS_PERSON."
    ]);
    exit;
}

// Employee name: taken from RELATION column (or fallback to NAME_FIRST / NAME_MIDDLE / NAME_LAST)
$employee_name = trim($row['RELATION'] ?? '');
if ($employee_name === '') {
    $name_parts = array_filter([
        trim($row['NAME_FIRST'] ?? ''),
        trim($row['NAME_MIDDLE'] ?? ''),
        trim($row['NAME_LAST'] ?? '')
    ]);
    $employee_name = !empty($name_parts) ? implode(' ', $name_parts) : trim($row['NAME_FIRST'] ?? '');
}

echo json_encode([
    'success'        => true,
    'found'          => true,
    'employee_id'    => trim($row['REG_CATEG_IDNO'] ?: $employee_id),
    'patient_id'     => trim($row['REG_CATEG_IDNO'] ?: $employee_id),
    'id_no_name'     => trim($row['ID_NO_NAME'] ?? ''),
    'employee_name'  => $employee_name,
    'contact_number' => trim($row['CELLPHONE_1_NR'] ?? $row['PHONE_1_NR'] ?? ''),
    'message'        => "Employee details fetched successfully from NGES_HIS_PERSON."
]);
