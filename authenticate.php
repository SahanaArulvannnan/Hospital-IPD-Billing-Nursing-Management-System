<?php
session_start();
require_once 'config.php';

// Only process POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit;
}

// Sanitize inputs
$input_user = trim($_POST['username'] ?? '');
$input_pass = $_POST['password'] ?? '';          

// Basic validation
if (empty($input_user) || empty($input_pass)) {
    header('Location: login.php?error=missing_fields');
    exit;
}

// Database connection using constants from config.php
$conn = oci_connect(DB_USERNAME, DB_PASSWORD, DB_TNS);

if (!$conn) {
    $e = oci_error();
    error_log('DB Connection Error: ' . $e['message']);
    header('Location: login.php?error=db_error');
    exit;
}

// Parameterized query — safe from SQL injection
$userCol = defined('DB_USER_COL') ? DB_USER_COL : 'USERNAME';
$query = 'SELECT PASSWORD FROM ' . DB_TABLE . ' WHERE ' . $userCol . ' = :uname';
$stmt  = oci_parse($conn, $query);

if (!$stmt) {
    $e = oci_error($conn);
    error_log('OCI Parse Error: ' . $e['message']);
    oci_close($conn);
    header('Location: login.php?error=db_error');
    exit;
}

oci_bind_by_name($stmt, ':uname', $input_user);

$exec = oci_execute($stmt);

if (!$exec) {
    $e = oci_error($stmt);
    error_log('OCI Execute Error: ' . $e['message']);
    oci_free_statement($stmt);
    oci_close($conn);
    header('Location: login.php?error=db_error');
    exit;
}

$row = oci_fetch_assoc($stmt);

// Always free resources
oci_free_statement($stmt);
oci_close($conn);

if ($row) {
    $hashed_password = trim($row['PASSWORD']);

    // Detect hash type and verify accordingly:
    // - 32 chars = MD5 (used by USERS)
    // - 60 chars starting with $2y$ = bcrypt (PHP password_hash)
    if (strlen($hashed_password) === 32) {
        // MD5 comparison (legacy IHMS database passwords)
        $isValid = strtolower(md5($input_pass)) === strtolower($hashed_password);
    } else {
        // bcrypt / Argon2 (passwords created via PHP register.php)
        $isValid = password_verify($input_pass, $hashed_password);
    }

    if ($isValid) {
        // Regenerate session ID on login to prevent session fixation
        session_regenerate_id(true);

        $_SESSION['username']   = $input_user;
        $_SESSION['logged_in']  = true;
        $_SESSION['login_time'] = time();

        header('Location: dashboard.php');
        exit;
    } else {
        header('Location: login.php?error=invalid_password');
        exit;
    }
} else {
    header('Location: login.php?error=user_not_found');
    exit;
}
