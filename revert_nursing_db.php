<?php
/**
 * revert_nursing_db.php
 * Reverts the database updates made to nursing billing records for a date range:
 * 1. NGES_HIS_IPD_BILL_ITEM:
 *    - PATIENT_PAYBLE_AMOUNT = PAYBLE_AMOUNT
 *    - REMARK: removes "RECOVERD RS <amt> VIA SALARY"
 *    - HISTORY: removes "RECOVERD RS <amt> VIA SALARY"
 * 2. NGES_HIS_IPD_BILL_ITEM_HISTORY:
 *    - PATIENT_PAYBLE_AMOUNT = PAYBLE_AMOUNT
 *    - REMARK: removes "RECOVERD RS <amt> VIA SALARY"
 *    - HISTORY: removes "RECOVERD RS <amt> VIA SALARY"
 * 3. NGES_HIS_HOSPITAL_CREDIT_BILL:
 *    - PATIENT_AMOUNT = nursing amount
 *    - RECV_AMT = 0
 *    - HISTORY: removes "RECOVERD RS <amt> VIA SALARY"
 * 4. NGES_HIS_HOSPITAL_DUE:
 *    - DUE_AMOUNT = nursing amount
 *    - RECEIVED_AMOUNT = 0
 *    - BAL_AMOUNT = nursing amount
 *    - DUE_STATUS = 'due'
 *    - HISTORY: removes "RECOVERD RS <amt> VIA SALARY"
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors',     '1');

session_start();
require_once 'config.php';
header('Content-Type: application/json; charset=UTF-8');

/* ── Session Guard ── */
if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Session expired. Please log in again.']);
    exit;
}

if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time']) > SESSION_TIMEOUT) {
    session_unset();
    session_destroy();
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Session timed out. Please log in again.']);
    exit;
}
$_SESSION['login_time'] = time();

/* ── Collect & Validate Inputs ── */
$from_date = trim($_POST['from_date'] ?? $_GET['from_date'] ?? '');
$to_date   = trim($_POST['to_date']   ?? $_GET['to_date']   ?? '');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to_date)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid date format. Expected YYYY-MM-DD.']);
    exit;
}

if ($from_date > $to_date) {
    $temp = $from_date;
    $from_date = $to_date;
    $to_date = $temp;
}

/* ── Database Connection ── */
$conn = @oci_connect(DB_USERNAME, DB_PASSWORD, DB_TNS);
if (!$conn) {
    $e = oci_error();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Oracle Database Connection Error: ' . ($e['message'] ?? 'Unable to connect.')]);
    exit;
}

$counts = [
    'bill_item'         => 0,
    'bill_item_history' => 0,
    'credit_bill'       => 0,
    'hospital_due'      => 0
];

/* ── 1. Revert NGES_HIS_IPD_BILL_ITEM ── */
$sql_bill_item = "
    UPDATE NGES_HIS_IPD_BILL_ITEM A
    SET A.PATIENT_PAYBLE_AMOUNT = A.PAYBLE_AMOUNT,
        A.REMARK = CASE 
            WHEN DBMS_LOB.SUBSTR(A.REMARK, 4000, 1) LIKE '%RECOVERD RS%' 
            THEN TO_CLOB(TRIM(REGEXP_REPLACE(REGEXP_REPLACE(DBMS_LOB.SUBSTR(A.REMARK, 4000, 1), '(\\s*\\|\\s*)?RECOVERD RS [0-9]+ VIA SALARY(\\s*\\|\\s*[0-9]{2}/[0-9]{2}/[0-9]{4})?(\\s*\\|\\s*)?', ''), '^\\s*\\|\\s*|\\s*\\|\\s*$', '')))
            ELSE A.REMARK
        END,
        A.HISTORY = CASE 
            WHEN DBMS_LOB.SUBSTR(A.HISTORY, 4000, 1) LIKE '%RECOVERD RS%'
            THEN NVL(TO_CLOB(TRIM(REGEXP_REPLACE(REGEXP_REPLACE(DBMS_LOB.SUBSTR(A.HISTORY, 4000, 1), '(\\s*\\|\\s*)?RECOVERD RS [0-9]+ VIA SALARY(\\s*\\|\\s*[0-9]{2}/[0-9]{2}/[0-9]{4})?(\\s*\\|\\s*)?', ''), '^\\s*\\|\\s*|\\s*\\|\\s*$', ''))), EMPTY_CLOB())
            ELSE A.HISTORY
        END
    WHERE TRUNC(A.BILL_DATE) BETWEEN TO_DATE(:from_date, 'YYYY-MM-DD') AND TO_DATE(:to_date, 'YYYY-MM-DD')
      AND LOWER(A.HEADER) = 'nursing'
      AND EXISTS (
          SELECT 1 FROM NGES_HIS_PERSON B
          WHERE B.PID = A.PID
            AND B.ID_TYPE = '10'
            AND B.ID_NO_NAME IS NOT NULL
      )
";

$stmt1 = oci_parse($conn, $sql_bill_item);
if (!$stmt1) {
    $e = oci_error($conn);
    oci_close($conn);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'SQL Parse Error (Revert Bill Item): ' . $e['message']]);
    exit;
}
oci_bind_by_name($stmt1, ':from_date', $from_date);
oci_bind_by_name($stmt1, ':to_date', $to_date);

$exec1 = @oci_execute($stmt1, OCI_NO_AUTO_COMMIT);
if (!$exec1) {
    $e = oci_error($stmt1);
    oci_rollback($conn);
    oci_free_statement($stmt1);
    oci_close($conn);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Execute Error (Revert Bill Item): ' . $e['message']]);
    exit;
}
$counts['bill_item'] = oci_num_rows($stmt1);
oci_free_statement($stmt1);

/* ── 2. Revert NGES_HIS_IPD_BILL_ITEM_HISTORY ── */
$sql_history = "
    UPDATE NGES_HIS_IPD_BILL_ITEM_HISTORY H
    SET H.PATIENT_PAYBLE_AMOUNT = H.PAYBLE_AMOUNT,
        H.REMARK = CASE 
            WHEN DBMS_LOB.SUBSTR(H.REMARK, 4000, 1) LIKE '%RECOVERD RS%' 
            THEN TO_CLOB(TRIM(REGEXP_REPLACE(REGEXP_REPLACE(DBMS_LOB.SUBSTR(H.REMARK, 4000, 1), '(\\s*\\|\\s*)?RECOVERD RS [0-9]+ VIA SALARY(\\s*\\|\\s*[0-9]{2}/[0-9]{2}/[0-9]{4})?(\\s*\\|\\s*)?', ''), '^\\s*\\|\\s*|\\s*\\|\\s*$', '')))
            ELSE H.REMARK
        END,
        H.HISTORY = CASE 
            WHEN DBMS_LOB.SUBSTR(H.HISTORY, 4000, 1) LIKE '%RECOVERD RS%'
            THEN NVL(TO_CLOB(TRIM(REGEXP_REPLACE(REGEXP_REPLACE(DBMS_LOB.SUBSTR(H.HISTORY, 4000, 1), '(\\s*\\|\\s*)?RECOVERD RS [0-9]+ VIA SALARY(\\s*\\|\\s*[0-9]{2}/[0-9]{2}/[0-9]{4})?(\\s*\\|\\s*)?', ''), '^\\s*\\|\\s*|\\s*\\|\\s*$', ''))), EMPTY_CLOB())
            ELSE H.HISTORY
        END
    WHERE TRUNC(H.BILL_DATE) BETWEEN TO_DATE(:from_date, 'YYYY-MM-DD') AND TO_DATE(:to_date, 'YYYY-MM-DD')
      AND LOWER(H.HEADER) = 'nursing'
      AND EXISTS (
          SELECT 1 FROM NGES_HIS_PERSON B
          WHERE B.PID = H.PID
            AND B.ID_TYPE = '10'
            AND B.ID_NO_NAME IS NOT NULL
      )
";

$stmt2 = oci_parse($conn, $sql_history);
if (!$stmt2) {
    $e = oci_error($conn);
    oci_rollback($conn);
    oci_close($conn);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'SQL Parse Error (Revert History): ' . $e['message']]);
    exit;
}
oci_bind_by_name($stmt2, ':from_date', $from_date);
oci_bind_by_name($stmt2, ':to_date', $to_date);

$exec2 = @oci_execute($stmt2, OCI_NO_AUTO_COMMIT);
if (!$exec2) {
    $e = oci_error($stmt2);
    oci_rollback($conn);
    oci_free_statement($stmt2);
    oci_close($conn);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Execute Error (Revert History): ' . $e['message']]);
    exit;
}
$counts['bill_item_history'] = oci_num_rows($stmt2);
oci_free_statement($stmt2);

/* ── 3. Revert NGES_HIS_HOSPITAL_CREDIT_BILL ── */
$sql_credit = "
    MERGE INTO NGES_HIS_HOSPITAL_CREDIT_BILL C
    USING (
        SELECT A.BILL_NO, ROUND(SUM(A.PAYBLE_AMOUNT)) as NURSING_AMT
        FROM NGES_HIS_IPD_BILL_ITEM A, NGES_HIS_PERSON B
        WHERE TRUNC(A.BILL_DATE) BETWEEN TO_DATE(:from_date, 'YYYY-MM-DD') AND TO_DATE(:to_date, 'YYYY-MM-DD')
          AND LOWER(A.HEADER) = 'nursing'
          AND B.PID = A.PID
          AND B.ID_TYPE = '10'
          AND B.ID_NO_NAME IS NOT NULL
          AND A.BILL_NO IS NOT NULL
        GROUP BY A.BILL_NO
    ) N
    ON (C.BILL_NO = N.BILL_NO)
    WHEN MATCHED THEN
    UPDATE SET 
        C.PATIENT_AMOUNT = N.NURSING_AMT,
        C.RECV_AMT = 0,
        C.HISTORY = CASE 
            WHEN DBMS_LOB.SUBSTR(C.HISTORY, 4000, 1) LIKE '%RECOVERD RS%'
            THEN TO_CLOB(TRIM(REGEXP_REPLACE(REGEXP_REPLACE(DBMS_LOB.SUBSTR(C.HISTORY, 4000, 1), '(\\s*\\|\\s*)?RECOVERD RS [0-9]+ VIA SALARY(\\s*\\|\\s*[0-9]{2}/[0-9]{2}/[0-9]{4})?(\\s*\\|\\s*)?', ''), '^\\s*\\|\\s*|\\s*\\|\\s*$', '')))
            ELSE C.HISTORY
        END
";

$stmt3 = oci_parse($conn, $sql_credit);
if (!$stmt3) {
    $e = oci_error($conn);
    oci_rollback($conn);
    oci_close($conn);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'SQL Parse Error (Revert Credit Bill): ' . $e['message']]);
    exit;
}
oci_bind_by_name($stmt3, ':from_date', $from_date);
oci_bind_by_name($stmt3, ':to_date', $to_date);

$exec3 = @oci_execute($stmt3, OCI_NO_AUTO_COMMIT);
if (!$exec3) {
    $e = oci_error($stmt3);
    oci_rollback($conn);
    oci_free_statement($stmt3);
    oci_close($conn);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Execute Error (Revert Credit Bill): ' . $e['message']]);
    exit;
}
$counts['credit_bill'] = oci_num_rows($stmt3);
oci_free_statement($stmt3);

/* ── 4. Revert NGES_HIS_HOSPITAL_DUE ── */
$sql_due = "
    MERGE INTO NGES_HIS_HOSPITAL_DUE D
    USING (
        SELECT A.BILL_NO, ROUND(SUM(A.PAYBLE_AMOUNT)) as NURSING_AMT
        FROM NGES_HIS_IPD_BILL_ITEM A, NGES_HIS_PERSON B
        WHERE TRUNC(A.BILL_DATE) BETWEEN TO_DATE(:from_date, 'YYYY-MM-DD') AND TO_DATE(:to_date, 'YYYY-MM-DD')
          AND LOWER(A.HEADER) = 'nursing'
          AND B.PID = A.PID
          AND B.ID_TYPE = '10'
          AND B.ID_NO_NAME IS NOT NULL
          AND A.BILL_NO IS NOT NULL
        GROUP BY A.BILL_NO
    ) N
    ON (D.BILL_NO = N.BILL_NO)
    WHEN MATCHED THEN
    UPDATE SET 
        D.DUE_AMOUNT = N.NURSING_AMT,
        D.RECEIVED_AMOUNT = 0,
        D.BAL_AMOUNT = N.NURSING_AMT,
        D.DUE_STATUS = 'due',
        D.HISTORY = CASE 
            WHEN DBMS_LOB.SUBSTR(D.HISTORY, 4000, 1) LIKE '%RECOVERD RS%'
            THEN TO_CLOB(TRIM(REGEXP_REPLACE(REGEXP_REPLACE(DBMS_LOB.SUBSTR(D.HISTORY, 4000, 1), '(\\s*\\|\\s*)?RECOVERD RS [0-9]+ VIA SALARY(\\s*\\|\\s*[0-9]{2}/[0-9]{2}/[0-9]{4})?(\\s*\\|\\s*)?', ''), '^\\s*\\|\\s*|\\s*\\|\\s*$', '')))
            ELSE D.HISTORY
        END
";

$stmt4 = oci_parse($conn, $sql_due);
if (!$stmt4) {
    $e = oci_error($conn);
    oci_rollback($conn);
    oci_close($conn);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'SQL Parse Error (Revert Hospital Due): ' . $e['message']]);
    exit;
}
oci_bind_by_name($stmt4, ':from_date', $from_date);
oci_bind_by_name($stmt4, ':to_date', $to_date);

$exec4 = @oci_execute($stmt4, OCI_NO_AUTO_COMMIT);
if (!$exec4) {
    $e = oci_error($stmt4);
    oci_rollback($conn);
    oci_free_statement($stmt4);
    oci_close($conn);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Execute Error (Revert Hospital Due): ' . $e['message']]);
    exit;
}
$counts['hospital_due'] = oci_num_rows($stmt4);
oci_free_statement($stmt4);

/* ── Commit Transaction ── */
$commit = @oci_commit($conn);
if (!$commit) {
    $e = oci_error($conn);
    oci_rollback($conn);
    oci_close($conn);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Transaction Commit Error: ' . $e['message']]);
    exit;
}

oci_close($conn);

echo json_encode([
    'success'    => true,
    'message'    => 'Database updates reverted successfully.',
    'from_date'  => $from_date,
    'to_date'    => $to_date,
    'counts'     => $counts
]);
