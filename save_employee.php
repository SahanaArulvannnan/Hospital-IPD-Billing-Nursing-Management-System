<?php
/**
 * save_employee.php
 * Handles baby / dependent registration and employee updates.
 * Saves/inserts records into NGES_HIS_PERSON table with appropriate suffix (S1, S2, D1, D2).
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors',     '1');

session_start();
require_once __DIR__ . '/config.php';

/* ── Session Guard ── */
if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php?error=session_expired'); exit;
}
if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time']) > SESSION_TIMEOUT) {
    session_unset(); session_destroy();
    header('Location: login.php?error=session_expired'); exit;
}
$_SESSION['login_time'] = time();

/* ── Only accept POST ── */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: employee_verify.php'); exit;
}

/* ── Helper: redirect back with error ── */
function fail(string $msg): void {
    $_SESSION['flash_error'] = $msg;
    header('Location: employee_verify.php');
    exit;
}

/* ── Collect & sanitize inputs ── */
$employee_id_raw = trim($_POST['employee_id']   ?? $_POST['patient_id'] ?? '');
$employee_name   = trim($_POST['employee_name']  ?? '');
$first_name      = trim($_POST['first_name']     ?? '');
$dob             = trim($_POST['dob']            ?? '');
$gender          = trim($_POST['gender']         ?? '');
$title           = trim($_POST['title']          ?? '');
$contact_number  = trim($_POST['contact_number'] ?? '');
$relation        = trim($_POST['relation']       ?? '');
$civil_status    = trim($_POST['civil_status']   ?? '');

$verified_by     = $_SESSION['username'] ?? 'system';

if ($employee_id_raw === '') {
    fail('Employee ID is required.');
}
if ($employee_name === '') {
    fail('Employee Name is required.');
}
if ($first_name === '') {
    fail('First Name is required.');
}
if ($dob === '') {
    fail('DOB is required.');
}
if ($gender === '') {
    fail('Gender is required.');
}
if ($title === '') {
    fail('Title is required.');
}
if ($contact_number === '') {
    fail('Contact Number 1 is required.');
}
if ($relation === '') {
    fail('Relation is required.');
}
if ($civil_status === '') {
    fail('Civil Status is required.');
}

// DOB validation
$d = DateTime::createFromFormat('Y-m-d', $dob);
if (!$d || $d->format('Y-m-d') !== $dob) {
    fail('Invalid DOB format. Please select a valid date.');
}
$dob_oracle = $dob;

// Extract base numeric CPF / Employee ID
preg_match('/^(\d+)/', $employee_id_raw, $matches);
$cpf_no = $matches[1] ?? $employee_id_raw;

/* ── Determine relation suffix, select_rel, and gender code ── */
$suffix     = '';
$select_rel = '1';
$sex_code   = 'm';

switch ($relation) {
    case 'Son 1':
        $suffix     = 'S1';
        $select_rel = '8';
        $sex_code   = 'm';
        break;
    case 'Son 2':
        $suffix     = 'S2';
        $select_rel = '8';
        $sex_code   = 'm';
        break;
    case 'Daughter 1':
        $suffix     = 'D1';
        $select_rel = '7';
        $sex_code   = 'f';
        break;
    case 'Daughter 2':
        $suffix     = 'D2';
        $select_rel = '7';
        $sex_code   = 'f';
        break;
    default:
        $suffix     = 'E';
        $select_rel = '1';
        $sex_code   = (strcasecmp($gender, 'Female') === 0 || strcasecmp($gender, 'f') === 0) ? 'f' : 'm';
        break;
}

// If gender was explicitly chosen in form, respect it
if ($gender !== '') {
    $sex_code = (strcasecmp($gender, 'Female') === 0 || strcasecmp($gender, 'f') === 0) ? 'f' : 'm';
}

if ($civil_status === '') {
    $civil_status = 'Single';
}

// Target REG_CATEG_IDNO (e.g. 44282D1 or 44282S1)
$target_reg_categ_idno = $cpf_no . $suffix;

/* ── Database Connection ── */
$conn = @oci_connect(DB_USERNAME, DB_PASSWORD, DB_TNS);
if (!$conn) {
    $e = oci_error();
    error_log('DB Connection failed in save_employee.php: ' . ($e['message'] ?? ''));
    fail('Database connection failed. Please try again.');
}

// If employee_name was blank, lookup the employee's name from NGES_HIS_PERSON
if ($employee_name === '') {
    $lookupSql = "
        SELECT RELATION, NAME_FIRST, NAME_MIDDLE, NAME_LAST
        FROM NGES_HIS_PERSON
        WHERE ID_NO_NAME = :cpf
          AND (REG_CATEG_IDNO LIKE '%E' OR ROWNUM = 1)
        ORDER BY CASE WHEN REG_CATEG_IDNO LIKE '%E' THEN 1 ELSE 2 END
    ";
    $lookupStmt = oci_parse($conn, $lookupSql);
    oci_bind_by_name($lookupStmt, ':cpf', $cpf_no);
    oci_execute($lookupStmt);
    $lRow = oci_fetch_assoc($lookupStmt);
    oci_free_statement($lookupStmt);
    if ($lRow) {
        $employee_name = trim($lRow['RELATION'] ?? '') ?: trim($lRow['NAME_FIRST'] ?? '');
    }
}

/* ── Check if record with this REG_CATEG_IDNO already exists ── */
$checkSql = "
    SELECT PID, SAP_ID, REG_CATEG_IDNO
    FROM NGES_HIS_PERSON
    WHERE UPPER(TRIM(REG_CATEG_IDNO)) = :target_idno
";
$checkStmt = oci_parse($conn, $checkSql);
oci_bind_by_name($checkStmt, ':target_idno', $target_reg_categ_idno);
oci_execute($checkStmt);
$personRow = oci_fetch_assoc($checkStmt);
oci_free_statement($checkStmt);

if ($personRow) {
    $target_pid = $personRow['PID'];

    /* ── UPDATE existing record ── */
    $updateSql = "
        UPDATE NGES_HIS_PERSON
        SET
            NAME_FIRST       = :first_name,
            RELATION         = :emp_name,
            SELECT_REL       = :select_rel,
            SEX              = :sex_code,
            TITLE            = :title,
            CELLPHONE_1_NR   = :contact,
            CIVIL_STATUS     = :civil_status,
            CONTACT_RELATION = :relation,
            DATE_BIRTH       = TO_TIMESTAMP(:dob, 'YYYY-MM-DD'),
            DATE_UPDATE      = SYSTIMESTAMP,
            MODIFY_ID        = :verified_by,
            MODIFY_TIME      = SYSTIMESTAMP
        WHERE PID = :pid
    ";

    $updateStmt = oci_parse($conn, $updateSql);
    oci_bind_by_name($updateStmt, ':first_name',  $first_name);
    oci_bind_by_name($updateStmt, ':emp_name',    $employee_name);
    oci_bind_by_name($updateStmt, ':select_rel',  $select_rel);
    oci_bind_by_name($updateStmt, ':sex_code',    $sex_code);
    oci_bind_by_name($updateStmt, ':title',       $title);
    oci_bind_by_name($updateStmt, ':contact',     $contact_number);
    oci_bind_by_name($updateStmt, ':civil_status',$civil_status);
    oci_bind_by_name($updateStmt, ':relation',    $relation);
    oci_bind_by_name($updateStmt, ':dob',         $dob_oracle);
    oci_bind_by_name($updateStmt, ':verified_by', $verified_by);
    oci_bind_by_name($updateStmt, ':pid',         $target_pid);

    $exec = @oci_execute($updateStmt, OCI_COMMIT_ON_SUCCESS);
    if (!$exec) {
        $e = oci_error($updateStmt);
        error_log('NGES_HIS_PERSON update error: ' . ($e['message'] ?? ''));
        oci_free_statement($updateStmt);
        oci_close($conn);
        fail('Failed to update record in NGES_HIS_PERSON database.');
    }
    oci_free_statement($updateStmt);

} else {
    /* ── INSERT new record into NGES_HIS_PERSON ── */
    // 1. Get next PID
    $pidSql = "SELECT NVL(MAX(PID), 0) + 1 AS NEXT_PID FROM NGES_HIS_PERSON";
    $pidStmt = oci_parse($conn, $pidSql);
    oci_execute($pidStmt);
    $pidRow = oci_fetch_assoc($pidStmt);
    $new_pid = (int)($pidRow['NEXT_PID'] ?? 1);
    oci_free_statement($pidStmt);

    // 2. Generate next available SAP_ID for child
    $sap_prefix = '400' . $cpf_no . '20';
    $chkSap = oci_parse($conn, "SELECT SAP_ID FROM NGES_HIS_PERSON WHERE SAP_ID LIKE :sap_pfx || '%'");
    oci_bind_by_name($chkSap, ':sap_pfx', $sap_prefix);
    oci_execute($chkSap);
    $existing_saps = [];
    while ($sRow = oci_fetch_assoc($chkSap)) {
        $existing_saps[] = trim($sRow['SAP_ID'] ?? '');
    }
    oci_free_statement($chkSap);

    $sap_seq = 1;
    while (in_array($sap_prefix . $sap_seq, $existing_saps)) {
        $sap_seq++;
    }
    $new_sap_id = $sap_prefix . $sap_seq;

    $insertSql = "
        INSERT INTO NGES_HIS_PERSON (
            PID, SAP_ID, REG_CATEG_IDNO, ID_NO_NAME, NAME_FIRST,
            RELATION, SELECT_REL, SEX, TITLE, DATE_BIRTH,
            CELLPHONE_1_NR, CIVIL_STATUS, CONTACT_RELATION,
            LOCATION_NR, ID_TYPE, STATUS, IN_EMERGENCY, IS_ADMITED, DATE_REG,
            CREATE_ID, CREATE_TIME
        ) VALUES (
            :pid, :sap_id, :target_idno, :cpf_no, :first_name,
            :emp_name, :select_rel, :sex_code, :title, TO_TIMESTAMP(:dob, 'YYYY-MM-DD'),
            :contact, :civil_status, :relation,
            'NLC', '10', 1, 0, 0, SYSTIMESTAMP,
            :verified_by, SYSTIMESTAMP
        )
    ";

    $insertStmt = oci_parse($conn, $insertSql);
    oci_bind_by_name($insertStmt, ':pid',         $new_pid);
    oci_bind_by_name($insertStmt, ':sap_id',      $new_sap_id);
    oci_bind_by_name($insertStmt, ':target_idno', $target_reg_categ_idno);
    oci_bind_by_name($insertStmt, ':cpf_no',      $cpf_no);
    oci_bind_by_name($insertStmt, ':first_name',  $first_name);
    oci_bind_by_name($insertStmt, ':emp_name',    $employee_name);
    oci_bind_by_name($insertStmt, ':select_rel',  $select_rel);
    oci_bind_by_name($insertStmt, ':sex_code',    $sex_code);
    oci_bind_by_name($insertStmt, ':title',       $title);
    oci_bind_by_name($insertStmt, ':dob',         $dob_oracle);
    oci_bind_by_name($insertStmt, ':contact',     $contact_number);
    oci_bind_by_name($insertStmt, ':civil_status',$civil_status);
    oci_bind_by_name($insertStmt, ':relation',    $relation);
    oci_bind_by_name($insertStmt, ':verified_by', $verified_by);

    $exec = @oci_execute($insertStmt, OCI_COMMIT_ON_SUCCESS);
    if (!$exec) {
        $e = oci_error($insertStmt);
        error_log('NGES_HIS_PERSON insert error: ' . ($e['message'] ?? ''));
        oci_free_statement($insertStmt);
        oci_close($conn);
        fail('Failed to insert record into NGES_HIS_PERSON database.');
    }
    oci_free_statement($insertStmt);
}

// Ensure employee master is present in EMPLOYEES table for reports
if ($employee_name !== '') {
    $syncSql = "
        MERGE INTO EMPLOYEES e
        USING (SELECT :emp_id AS EMP_ID FROM DUAL) src
        ON (UPPER(TRIM(e.EMP_ID)) = UPPER(TRIM(src.EMP_ID)))
        WHEN MATCHED THEN
          UPDATE SET FULL_NAME = :full_name, VERIFIED_BY = :verified_by
        WHEN NOT MATCHED THEN
          INSERT (EMP_ID, FULL_NAME, VERIFIED_BY, CREATED_AT)
          VALUES (:emp_id, :full_name, :verified_by, SYSDATE)
    ";
    $syncStmt = oci_parse($conn, $syncSql);
    if ($syncStmt) {
        oci_bind_by_name($syncStmt, ':emp_id',      $cpf_no);
        oci_bind_by_name($syncStmt, ':full_name',   $employee_name);
        oci_bind_by_name($syncStmt, ':verified_by', $verified_by);
        @oci_execute($syncStmt, OCI_COMMIT_ON_SUCCESS);
        oci_free_statement($syncStmt);
    }
}

oci_close($conn);

/* ── Success Redirect ── */
$_SESSION['flash_success'] = 'Registration successful';
header('Location: employee_verify.php');
exit;
