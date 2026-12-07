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

/* ── Fetch parent employee's record to inherit company/address/department fields ── */
$empSql = "
    SELECT *
    FROM NGES_HIS_PERSON
    WHERE (ID_NO_NAME = :cpf
       OR UPPER(TRIM(REG_CATEG_IDNO)) = :cpf || 'E'
       OR UPPER(TRIM(REG_CATEG_IDNO)) = :cpf)
    ORDER BY 
        CASE 
            WHEN UPPER(TRIM(REG_CATEG_IDNO)) = :cpf || 'E' THEN 1
            WHEN REG_CATEG_IDNO LIKE '%E' THEN 2
            WHEN UPPER(TRIM(NAME_FIRST)) = UPPER(TRIM(:emp_name)) THEN 3
            WHEN UPPER(TRIM(RELATION)) = UPPER(TRIM(:emp_name)) THEN 4
            ELSE 5
        END,
        PID ASC
";
$empStmt = oci_parse($conn, $empSql);
oci_bind_by_name($empStmt, ':cpf', $cpf_no);
oci_bind_by_name($empStmt, ':emp_name', $employee_name);
oci_execute($empStmt);
$empRow = oci_fetch_assoc($empStmt);
oci_free_statement($empStmt);

if ($empRow && $employee_name === '') {
    $employee_name = trim($empRow['RELATION'] ?? '') ?: trim($empRow['NAME_FIRST'] ?? '');
}

// Calculate age from DOB
$birthDate  = new DateTime($dob);
$todayDate  = new DateTime();
$diff       = $todayDate->diff($birthDate);
$age_years  = (int)$diff->y;
$age_months = (int)$diff->m;
$age_days   = (int)$diff->d;

// Helper to get non-null column from employee row
$getCol = function($col, $default = null) use ($empRow) {
    if (isset($empRow[$col]) && $empRow[$col] !== null && $empRow[$col] !== '') {
        return $empRow[$col];
    }
    return $default;
};

// Derived & inherited fields from parent employee
$user_name           = $target_reg_categ_idno;
$contact_person      = $employee_name;
$contact_pid         = (string)($empRow['PID'] ?? '');
$parent_pid          = 0;      // PARENT column: always 0 (matches existing family records)
$parent_nr           = null;   // PARENT_NR column: always null (matches existing family records)

$addr_str            = $getCol('ADDR_STR');
$addr_str_nr         = $getCol('ADDR_STR_NR', 0);
$area                = $getCol('AREA');
$addr_zip            = $getCol('ADDR_ZIP');
$preorganization     = $getCol('PREORGANIZATION');
$addr_citytown_nr    = $getCol('ADDR_CITYTOWN_NR', 0);
$addr_citytown_name  = $getCol('ADDR_CITYTOWN_NAME');
$addr_is_valid       = $getCol('ADDR_IS_VALID', 0);

/* ── Fallback: If employee's ADDR_STR is empty, fetch address from family member under same CPF ── */
if (empty($addr_str) || trim((string)$addr_str) === '') {
    $familyAddrSql = "
        SELECT ADDR_STR, ADDR_STR_NR, AREA, ADDR_ZIP, PREORGANIZATION, ADDR_CITYTOWN_NR, ADDR_CITYTOWN_NAME
        FROM NGES_HIS_PERSON
        WHERE ID_NO_NAME = :cpf
          AND ADDR_STR IS NOT NULL
          AND TRIM(ADDR_STR) IS NOT NULL
        ORDER BY
            CASE
                WHEN REG_CATEG_IDNO LIKE '%E' THEN 1
                WHEN REG_CATEG_IDNO LIKE '%W' THEN 2
                WHEN REG_CATEG_IDNO LIKE '%M' THEN 3
                WHEN REG_CATEG_IDNO LIKE '%F' THEN 4
                ELSE 5
            END,
            PID ASC
    ";
    $familyAddrStmt = oci_parse($conn, $familyAddrSql);
    oci_bind_by_name($familyAddrStmt, ':cpf', $cpf_no);
    oci_execute($familyAddrStmt);
    $familyAddrRow = oci_fetch_assoc($familyAddrStmt);
    oci_free_statement($familyAddrStmt);

    if ($familyAddrRow) {
        $addr_str = $familyAddrRow['ADDR_STR'];
        if (empty($addr_str_nr) || $addr_str_nr == 0) $addr_str_nr = $familyAddrRow['ADDR_STR_NR'] ?? 0;
        if (empty($area)) $area = $familyAddrRow['AREA'] ?? null;
        if (empty($addr_zip) || $addr_zip == 0) $addr_zip = $familyAddrRow['ADDR_ZIP'] ?? null;
        if (empty($preorganization)) $preorganization = $familyAddrRow['PREORGANIZATION'] ?? null;
        if (empty($addr_citytown_nr) || $addr_citytown_nr == 0) $addr_citytown_nr = $familyAddrRow['ADDR_CITYTOWN_NR'] ?? 0;
        if (empty($addr_citytown_name)) $addr_citytown_name = $familyAddrRow['ADDR_CITYTOWN_NAME'] ?? null;

        // Also update employee record if employee was missing ADDR_STR
        if ($empRow && (empty($empRow['ADDR_STR']) || trim((string)$empRow['ADDR_STR']) === '')) {
            $syncEmpAddr = oci_parse($conn, "UPDATE NGES_HIS_PERSON SET ADDR_STR = :addr WHERE PID = :pid");
            oci_bind_by_name($syncEmpAddr, ':addr', $addr_str);
            oci_bind_by_name($syncEmpAddr, ':pid', $empRow['PID']);
            @oci_execute($syncEmpAddr, OCI_COMMIT_ON_SUCCESS);
            oci_free_statement($syncEmpAddr);
        }
    }
}

$citizenship         = $getCol('CITIZENSHIP', 'Indian');
$phone_1_nr          = $getCol('PHONE_1_NR');
$phone_2_nr          = $getCol('PHONE_2_NR');
$cellphone_2_nr      = $getCol('CELLPHONE_2_NR') ?: $getCol('CELLPHONE_1_NR');
$fax                 = $getCol('FAX');
$email               = $getCol('EMAIL');
$religion            = $getCol('RELIGION');
$vip                 = $getCol('VIP');
$foreigner           = $getCol('FOREIGNER');
$location_nr         = $getCol('LOCATION_NR', 'NLC');
$counter_nr          = $getCol('COUNTER_NR');
$id_type             = $getCol('ID_TYPE', '10');
$reg_categ_type      = $getCol('REG_CATEG_TYPE');
$sel_department      = $getCol('SEL_DEPARTMENT');
$sel_unit            = $getCol('SEL_UNIT');
$service_type        = $getCol('SERVICE_TYPE');
$billing_category_nr = $getCol('BILLING_CATEGORY_NR');
$discount_scheme     = $getCol('DISCOUNT_SCHEME');
$registration_type   = $getCol('REGISTRATION_TYPE', 1);
$designation         = $getCol('DESIGNATION');
$emp_grade           = $getCol('EMP_GRADE');
$emp_income          = $getCol('EMP_INCOME');
$is_entitled         = $getCol('IS_ENTITLED', 0);
$emp_id_req          = $getCol('EMP_ID_REQ', 1);
$fully_discountable  = $getCol('FULLY_DISCOUNTABLE', 1);
$registered_as       = $getCol('REGISTERED_AS');
$identity_type       = $getCol('IDENTITY_TYPE');
$medi_claim          = $getCol('MEDI_CLAIM');

$now_history_ts      = date('Y-m-d H:i:s');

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

    /* ── Read existing HISTORY if present to append or initialize ── */
    $existHist = '';
    $hQuery = oci_parse($conn, "SELECT HISTORY FROM NGES_HIS_PERSON WHERE PID = :pid");
    oci_bind_by_name($hQuery, ':pid', $target_pid);
    oci_execute($hQuery);
    $hRow = oci_fetch_assoc($hQuery);
    if ($hRow && !empty($hRow['HISTORY'])) {
        $existHist = is_object($hRow['HISTORY']) ? $hRow['HISTORY']->load() : (string)$hRow['HISTORY'];
    }
    oci_free_statement($hQuery);

    if (empty($existHist) || trim($existHist) === '') {
        $updated_history = "Create: {$now_history_ts} {$verified_by}\n";
    } else {
        $updated_history = rtrim($existHist, "\r\n") . "\nUpdate: {$now_history_ts} {$verified_by}\n";
    }

    /* ── UPDATE existing record ── */
    $updateSql = "
        UPDATE NGES_HIS_PERSON
        SET
            NAME_FIRST          = :first_name,
            RELATION            = :emp_name,
            SELECT_REL          = :select_rel,
            SEX                 = :sex_code,
            TITLE               = :title,
            CELLPHONE_1_NR      = :contact,
            CIVIL_STATUS        = :civil_status,
            CONTACT_RELATION    = :relation,
            DATE_BIRTH          = TO_TIMESTAMP(:dob, 'YYYY-MM-DD'),
            AGE                 = :age,
            AGE1                = :age1,
            AGE2                = :age2,
            DATE_UPDATE         = SYSTIMESTAMP,
            MODIFY_ID           = :verified_by,
            MODIFY_TIME         = SYSTIMESTAMP,
            HISTORY             = :history,
            USER_NAME           = NVL(USER_NAME, :user_name),
            CONTACT_PERSON      = :contact_person,
            CONTACT_PID         = :contact_pid,
            PARENT              = :parent_pid,
            PARENT_NR           = :parent_nr,
            ADDR_STR            = :addr_str,
            ADDR_STR_NR         = :addr_str_nr,
            AREA                = :area,
            ADDR_ZIP            = :addr_zip,
            PREORGANIZATION     = :preorganization,
            ADDR_CITYTOWN_NR    = :addr_citytown_nr,
            ADDR_CITYTOWN_NAME  = :addr_citytown_name,
            ADDR_IS_VALID       = :addr_is_valid,
            CITIZENSHIP         = :citizenship,
            PHONE_1_NR          = :phone_1_nr,
            PHONE_2_NR          = :phone_2_nr,
            CELLPHONE_2_NR      = :cellphone_2_nr,
            FAX                 = :fax,
            EMAIL               = :email,
            RELIGION            = :religion,
            VIP                 = :vip,
            FOREIGNER           = :foreigner,
            LOCATION_NR         = :location_nr,
            COUNTER_NR          = :counter_nr,
            ID_TYPE             = :id_type,
            REG_CATEG_TYPE      = :reg_categ_type,
            SEL_DEPARTMENT      = :sel_department,
            SEL_UNIT            = :sel_unit,
            SERVICE_TYPE        = :service_type,
            BILLING_CATEGORY_NR = :billing_category_nr,
            DISCOUNT_SCHEME     = :discount_scheme,
            REGISTRATION_TYPE   = :registration_type,
            DESIGNATION         = :designation,
            EMP_GRADE           = :emp_grade,
            EMP_INCOME          = :emp_income,
            IS_ENTITLED         = :is_entitled,
            EMP_ID_REQ          = :emp_id_req,
            FULLY_DISCOUNTABLE  = :fully_discountable,
            REGISTERED_AS       = :registered_as,
            IDENTITY_TYPE       = :identity_type,
            MEDI_CLAIM          = :medi_claim
        WHERE PID = :pid
    ";

    $updateStmt = oci_parse($conn, $updateSql);
    oci_bind_by_name($updateStmt, ':first_name',          $first_name);
    oci_bind_by_name($updateStmt, ':emp_name',            $employee_name);
    oci_bind_by_name($updateStmt, ':select_rel',          $select_rel);
    oci_bind_by_name($updateStmt, ':sex_code',            $sex_code);
    oci_bind_by_name($updateStmt, ':title',               $title);
    oci_bind_by_name($updateStmt, ':contact',             $contact_number);
    oci_bind_by_name($updateStmt, ':civil_status',        $civil_status);
    oci_bind_by_name($updateStmt, ':relation',            $relation);
    oci_bind_by_name($updateStmt, ':dob',                 $dob_oracle);
    oci_bind_by_name($updateStmt, ':age',                 $age_years);
    oci_bind_by_name($updateStmt, ':age1',                $age_months);
    oci_bind_by_name($updateStmt, ':age2',                $age_days);
    oci_bind_by_name($updateStmt, ':verified_by',         $verified_by);
    oci_bind_by_name($updateStmt, ':history',             $updated_history);
    oci_bind_by_name($updateStmt, ':user_name',           $user_name);
    oci_bind_by_name($updateStmt, ':contact_person',      $contact_person);
    oci_bind_by_name($updateStmt, ':contact_pid',         $contact_pid);
    oci_bind_by_name($updateStmt, ':parent_pid',          $parent_pid);
    oci_bind_by_name($updateStmt, ':parent_nr',           $parent_nr);
    oci_bind_by_name($updateStmt, ':addr_str',            $addr_str);
    oci_bind_by_name($updateStmt, ':addr_str_nr',         $addr_str_nr);
    oci_bind_by_name($updateStmt, ':area',                $area);
    oci_bind_by_name($updateStmt, ':addr_zip',            $addr_zip);
    oci_bind_by_name($updateStmt, ':preorganization',     $preorganization);
    oci_bind_by_name($updateStmt, ':addr_citytown_nr',    $addr_citytown_nr);
    oci_bind_by_name($updateStmt, ':addr_citytown_name',  $addr_citytown_name);
    oci_bind_by_name($updateStmt, ':addr_is_valid',       $addr_is_valid);
    oci_bind_by_name($updateStmt, ':citizenship',         $citizenship);
    oci_bind_by_name($updateStmt, ':phone_1_nr',          $phone_1_nr);
    oci_bind_by_name($updateStmt, ':phone_2_nr',          $phone_2_nr);
    oci_bind_by_name($updateStmt, ':cellphone_2_nr',      $cellphone_2_nr);
    oci_bind_by_name($updateStmt, ':fax',                 $fax);
    oci_bind_by_name($updateStmt, ':email',               $email);
    oci_bind_by_name($updateStmt, ':religion',            $religion);
    oci_bind_by_name($updateStmt, ':vip',                 $vip);
    oci_bind_by_name($updateStmt, ':foreigner',           $foreigner);
    oci_bind_by_name($updateStmt, ':location_nr',         $location_nr);
    oci_bind_by_name($updateStmt, ':counter_nr',          $counter_nr);
    oci_bind_by_name($updateStmt, ':id_type',             $id_type);
    oci_bind_by_name($updateStmt, ':reg_categ_type',      $reg_categ_type);
    oci_bind_by_name($updateStmt, ':sel_department',      $sel_department);
    oci_bind_by_name($updateStmt, ':sel_unit',            $sel_unit);
    oci_bind_by_name($updateStmt, ':service_type',        $service_type);
    oci_bind_by_name($updateStmt, ':billing_category_nr', $billing_category_nr);
    oci_bind_by_name($updateStmt, ':discount_scheme',     $discount_scheme);
    oci_bind_by_name($updateStmt, ':registration_type',   $registration_type);
    oci_bind_by_name($updateStmt, ':designation',         $designation);
    oci_bind_by_name($updateStmt, ':emp_grade',           $emp_grade);
    oci_bind_by_name($updateStmt, ':emp_income',          $emp_income);
    oci_bind_by_name($updateStmt, ':is_entitled',         $is_entitled);
    oci_bind_by_name($updateStmt, ':emp_id_req',          $emp_id_req);
    oci_bind_by_name($updateStmt, ':fully_discountable',  $fully_discountable);
    oci_bind_by_name($updateStmt, ':registered_as',       $registered_as);
    oci_bind_by_name($updateStmt, ':identity_type',       $identity_type);
    oci_bind_by_name($updateStmt, ':medi_claim',          $medi_claim);
    oci_bind_by_name($updateStmt, ':pid',                 $target_pid);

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
            AGE, AGE1, AGE2,
            CELLPHONE_1_NR, CIVIL_STATUS, CONTACT_RELATION,
            STATUS, IN_EMERGENCY, IS_ADMITED, DATE_REG,
            CREATE_ID, CREATE_TIME, USER_NAME,
            CONTACT_PERSON, CONTACT_PID, PARENT, PARENT_NR,
            ADDR_STR, ADDR_STR_NR, AREA, ADDR_ZIP, PREORGANIZATION,
            ADDR_CITYTOWN_NR, ADDR_CITYTOWN_NAME, ADDR_IS_VALID,
            CITIZENSHIP, PHONE_1_NR, PHONE_2_NR, CELLPHONE_2_NR,
            FAX, EMAIL, RELIGION, VIP, FOREIGNER,
            LOCATION_NR, COUNTER_NR, ID_TYPE, REG_CATEG_TYPE,
            SEL_DEPARTMENT, SEL_UNIT, SERVICE_TYPE,
            BILLING_CATEGORY_NR, DISCOUNT_SCHEME, REGISTRATION_TYPE,
            DESIGNATION, EMP_GRADE, EMP_INCOME,
            IS_ENTITLED, EMP_ID_REQ, FULLY_DISCOUNTABLE,
            REGISTERED_AS, IDENTITY_TYPE, MEDI_CLAIM, HISTORY,
            REGISTRATION_FEE, IS_BLOOD_DONOR, ISHANDICAPPED,
            MOTHER_PID, FATHER_PID, SPOUSEID
        ) VALUES (
            :pid, :sap_id, :target_idno, :cpf_no, :first_name,
            :emp_name, :select_rel, :sex_code, :title, TO_TIMESTAMP(:dob, 'YYYY-MM-DD'),
            :age, :age1, :age2,
            :contact, :civil_status, :relation,
            1, 0, 0, SYSTIMESTAMP,
            :verified_by, SYSTIMESTAMP, :user_name,
            :contact_person, :contact_pid, :parent_pid, :parent_nr,
            :addr_str, :addr_str_nr, :area, :addr_zip, :preorganization,
            :addr_citytown_nr, :addr_citytown_name, :addr_is_valid,
            :citizenship, :phone_1_nr, :phone_2_nr, :cellphone_2_nr,
            :fax, :email, :religion, :vip, :foreigner,
            :location_nr, :counter_nr, :id_type, :reg_categ_type,
            :sel_department, :sel_unit, :service_type,
            :billing_category_nr, :discount_scheme, :registration_type,
            :designation, :emp_grade, :emp_income,
            :is_entitled, :emp_id_req, :fully_discountable,
            :registered_as, :identity_type, :medi_claim, :history,
            0, 0, 0,
            0, 0, 0
        )
    ";

    $new_history = "Create: {$now_history_ts} {$verified_by}\n";

    $insertStmt = oci_parse($conn, $insertSql);
    oci_bind_by_name($insertStmt, ':pid',                 $new_pid);
    oci_bind_by_name($insertStmt, ':sap_id',              $new_sap_id);
    oci_bind_by_name($insertStmt, ':target_idno',         $target_reg_categ_idno);
    oci_bind_by_name($insertStmt, ':cpf_no',              $cpf_no);
    oci_bind_by_name($insertStmt, ':first_name',          $first_name);
    oci_bind_by_name($insertStmt, ':emp_name',            $employee_name);
    oci_bind_by_name($insertStmt, ':select_rel',          $select_rel);
    oci_bind_by_name($insertStmt, ':sex_code',            $sex_code);
    oci_bind_by_name($insertStmt, ':title',               $title);
    oci_bind_by_name($insertStmt, ':dob',                 $dob_oracle);
    oci_bind_by_name($insertStmt, ':age',                 $age_years);
    oci_bind_by_name($insertStmt, ':age1',                $age_months);
    oci_bind_by_name($insertStmt, ':age2',                $age_days);
    oci_bind_by_name($insertStmt, ':contact',             $contact_number);
    oci_bind_by_name($insertStmt, ':civil_status',        $civil_status);
    oci_bind_by_name($insertStmt, ':relation',            $relation);
    oci_bind_by_name($insertStmt, ':verified_by',         $verified_by);
    oci_bind_by_name($insertStmt, ':user_name',           $user_name);
    oci_bind_by_name($insertStmt, ':contact_person',      $contact_person);
    oci_bind_by_name($insertStmt, ':contact_pid',         $contact_pid);
    oci_bind_by_name($insertStmt, ':parent_pid',          $parent_pid);
    oci_bind_by_name($insertStmt, ':parent_nr',           $parent_nr);
    oci_bind_by_name($insertStmt, ':addr_str',            $addr_str);
    oci_bind_by_name($insertStmt, ':addr_str_nr',         $addr_str_nr);
    oci_bind_by_name($insertStmt, ':area',                $area);
    oci_bind_by_name($insertStmt, ':addr_zip',            $addr_zip);
    oci_bind_by_name($insertStmt, ':preorganization',     $preorganization);
    oci_bind_by_name($insertStmt, ':addr_citytown_nr',    $addr_citytown_nr);
    oci_bind_by_name($insertStmt, ':addr_citytown_name',  $addr_citytown_name);
    oci_bind_by_name($insertStmt, ':addr_is_valid',       $addr_is_valid);
    oci_bind_by_name($insertStmt, ':citizenship',         $citizenship);
    oci_bind_by_name($insertStmt, ':phone_1_nr',          $phone_1_nr);
    oci_bind_by_name($insertStmt, ':phone_2_nr',          $phone_2_nr);
    oci_bind_by_name($insertStmt, ':cellphone_2_nr',      $cellphone_2_nr);
    oci_bind_by_name($insertStmt, ':fax',                 $fax);
    oci_bind_by_name($insertStmt, ':email',               $email);
    oci_bind_by_name($insertStmt, ':religion',            $religion);
    oci_bind_by_name($insertStmt, ':vip',                 $vip);
    oci_bind_by_name($insertStmt, ':foreigner',           $foreigner);
    oci_bind_by_name($insertStmt, ':location_nr',         $location_nr);
    oci_bind_by_name($insertStmt, ':counter_nr',          $counter_nr);
    oci_bind_by_name($insertStmt, ':id_type',             $id_type);
    oci_bind_by_name($insertStmt, ':reg_categ_type',      $reg_categ_type);
    oci_bind_by_name($insertStmt, ':sel_department',      $sel_department);
    oci_bind_by_name($insertStmt, ':sel_unit',            $sel_unit);
    oci_bind_by_name($insertStmt, ':service_type',        $service_type);
    oci_bind_by_name($insertStmt, ':billing_category_nr', $billing_category_nr);
    oci_bind_by_name($insertStmt, ':discount_scheme',     $discount_scheme);
    oci_bind_by_name($insertStmt, ':registration_type',   $registration_type);
    oci_bind_by_name($insertStmt, ':designation',         $designation);
    oci_bind_by_name($insertStmt, ':emp_grade',           $emp_grade);
    oci_bind_by_name($insertStmt, ':emp_income',          $emp_income);
    oci_bind_by_name($insertStmt, ':is_entitled',         $is_entitled);
    oci_bind_by_name($insertStmt, ':emp_id_req',          $emp_id_req);
    oci_bind_by_name($insertStmt, ':fully_discountable',  $fully_discountable);
    oci_bind_by_name($insertStmt, ':registered_as',       $registered_as);
    oci_bind_by_name($insertStmt, ':identity_type',       $identity_type);
    oci_bind_by_name($insertStmt, ':medi_claim',          $medi_claim);
    oci_bind_by_name($insertStmt, ':history',             $new_history);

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
