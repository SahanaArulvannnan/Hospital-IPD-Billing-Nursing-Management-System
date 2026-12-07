<?php
// Database configuration — keep this file outside the web root in production
// e.g. move to C:\wamp64\www\config\db_config.php and update the require path

define('DB_USERNAME', 'system');
define('DB_PASSWORD', '27082007');
define('DB_TNS',
    "(DESCRIPTION=(ADDRESS=(PROTOCOL=TCP)(HOST=localhost)(PORT=1521))" .
    "(CONNECT_DATA=(SID=orcl)))"
);
define('DB_TABLE', 'USERS');
define('DB_USER_COL', 'USERNAME');

// Session timeout in seconds (30 minutes)
define('SESSION_TIMEOUT', 1800);

// Default timezone (IST - Indian Standard Time)
date_default_timezone_set('Asia/Kolkata');

/* ── Email / SMTP Configuration ──
 * Driver options:
 *   'smtp'      - Connects directly to an external SMTP server (Gmail, Outlook, Office 365, etc.)
 *   'mail'      - Uses standard PHP mail() function
 *   'save_only' - Local test mode: saves .eml and generated excel file to /sent_emails/ directory
 */
define('MAIL_DRIVER', 'smtp');

// SMTP Server Settings
// For Gmail: host = 'smtp.gmail.com', port = 587, secure = 'tls' (or port 465 with 'ssl')
// NOTE: For Gmail, use an App Password (Google Account -> Security -> 2-Step Verification -> App Passwords)
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls'); // 'tls', 'ssl', or '' (none)
define('SMTP_AUTH', true);
define('SMTP_USERNAME', 'nges.hospital.reports@gmail.com'); 
define('SMTP_PASSWORD', 'giyl aqsf zazx wyhi');

// Default Sender Information
define('MAIL_FROM_ADDRESS', 'nges.hospital.reports@gmail.com');
define('MAIL_FROM_NAME', 'Hospital Billing & Records System');

