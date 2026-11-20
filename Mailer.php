<?php
/**
 * Mailer.php
 * Standalone, robust SMTP and MIME Mailer for sending emails with Excel attachments.
 * Works without external libraries or Composer. Supports TLS, SSL, AUTH LOGIN,
 * multi-recipient routing, CC, and local test saving.
 */

class Mailer
{
    /**
     * Send an email with optional attachments.
     *
     * @param string|array $to           Recipient email address(es)
     * @param string       $subject      Email subject line
     * @param string       $htmlBody     HTML formatted message body
     * @param string       $textBody     Plain text fallback (optional)
     * @param array        $attachments  List of attachments: [['name' => 'filename.xls', 'content' => $bytes, 'type' => 'mime/type']]
     * @param string|array $cc           CC email address(es) (optional)
     * @param array        $customConfig Optional runtime overrides for SMTP/Mail config
     * @return array ['success' => bool, 'message' => string, 'details' => array]
     */
    public static function send(
        $to,
        string $subject,
        string $htmlBody,
        string $textBody = '',
        array $attachments = [],
        $cc = [],
        array $customConfig = []
    ): array {
        // Resolve configuration with config.php defaults
        $driver    = $customConfig['driver'] ?? (defined('MAIL_DRIVER') ? MAIL_DRIVER : 'smtp');
        $host      = trim($customConfig['smtp_host'] ?? (defined('SMTP_HOST') ? SMTP_HOST : 'smtp.gmail.com'));
        $port      = (int)($customConfig['smtp_port'] ?? (defined('SMTP_PORT') ? SMTP_PORT : 587));
        $secure    = strtolower(trim($customConfig['smtp_secure'] ?? (defined('SMTP_SECURE') ? SMTP_SECURE : 'tls')));
        $username  = trim($customConfig['smtp_username'] ?? (defined('SMTP_USERNAME') ? SMTP_USERNAME : ''));
        $password  = $customConfig['smtp_password'] ?? (defined('SMTP_PASSWORD') ? SMTP_PASSWORD : '');
        $fromEmail = trim($customConfig['from_email'] ?? (defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : 'noreply@hospital.local'));
        $fromName  = trim($customConfig['from_name'] ?? (defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'Hospital Billing System'));

        // For Gmail / external authenticated SMTP, ensure fromEmail matches the authenticated username
        // to prevent Google anti-spoofing filters from sending emails directly to the Spam folder.
        if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
            if ($fromEmail === 'noreply@hospital.local' || empty($fromEmail) || strpos($host, 'gmail') !== false) {
                $fromEmail = $username;
            }
        }

        // Parse and validate recipients
        $toRecipients = self::parseAddresses($to);
        $ccRecipients = self::parseAddresses($cc);

        if (empty($toRecipients)) {
            return [
                'success' => false,
                'message' => 'Please provide at least one valid recipient email address.'
            ];
        }

        if (empty($textBody)) {
            $textBody = strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $htmlBody));
        }

        // Check if test / simulation mode is explicitly requested or if credentials are empty in 'smtp' mode
        if ($driver === 'save_only' || $driver === 'test') {
            return self::saveLocally($toRecipients, $ccRecipients, $fromEmail, $fromName, $subject, $htmlBody, $textBody, $attachments, 'Test Mode (Saved Locally)');
        }

        // If SMTP driver selected but no username/password configured and host is default external
        if ($driver === 'smtp' && empty($username) && empty($customConfig['allow_unauth'])) {
            // Check if local test mode fallback should be suggested or used
            return [
                'success' => false,
                'message' => 'SMTP Username/Password is not configured. Please enter your SMTP credentials (or Google App Password) in the email dialog, or configure them in config.php. Alternatively, choose "Local Test Mode" to verify the generated Excel sheet without sending.',
                'need_credentials' => true
            ];
        }

        if ($driver === 'mail') {
            return self::sendViaPhpMail($toRecipients, $ccRecipients, $fromEmail, $fromName, $subject, $htmlBody, $textBody, $attachments);
        }

        // Standard SMTP Socket Transmission
        return self::sendViaSmtpSocket(
            $host,
            $port,
            $secure,
            $username,
            $password,
            $fromEmail,
            $fromName,
            $toRecipients,
            $ccRecipients,
            $subject,
            $htmlBody,
            $textBody,
            $attachments
        );
    }

    /**
     * Send email using a direct socket connection to an SMTP server.
     */
    private static function sendViaSmtpSocket(
        string $host,
        int $port,
        string $secure,
        string $username,
        string $password,
        string $fromEmail,
        string $fromName,
        array $toRecipients,
        array $ccRecipients,
        string $subject,
        string $htmlBody,
        string $textBody,
        array $attachments
    ): array {
        $timeout = 25; // seconds
        $protocol = ($secure === 'ssl') ? 'ssl://' : 'tcp://';
        $socketAddress = $protocol . $host . ':' . $port;

        $contextOptions = [
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true
            ]
        ];
        $streamContext = stream_context_create($contextOptions);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($socketAddress, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $streamContext);

        if (!$socket) {
            return [
                'success' => false,
                'message' => "Could not connect to SMTP server {$host}:{$port}. Error: {$errstr} ({$errno}). Please check your server host, port, or firewall settings."
            ];
        }

        stream_set_timeout($socket, $timeout);

        // Helper closures for SMTP communication
        $readResponse = function () use ($socket) {
            $response = '';
            while ($line = fgets($socket, 1024)) {
                $response .= $line;
                // If the 4th character is a space, this is the final line of a multiline response
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return trim($response);
        };

        $sendCommand = function (string $cmd) use ($socket, $readResponse) {
            fwrite($socket, $cmd . "\r\n");
            return $readResponse();
        };

        // 1. Initial Greeting Banner
        $greeting = $readResponse();
        if (substr($greeting, 0, 3) !== '220') {
            fclose($socket);
            return [
                'success' => false,
                'message' => "SMTP greeting error from {$host}: {$greeting}"
            ];
        }

        // 2. Send EHLO
        $clientHost = !empty($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : '127.0.0.1';
        $ehloResp = $sendCommand("EHLO {$clientHost}");
        if (substr($ehloResp, 0, 3) !== '250') {
            $ehloResp = $sendCommand("HELO {$clientHost}");
            if (substr($ehloResp, 0, 3) !== '250') {
                fclose($socket);
                return ['success' => false, 'message' => "SMTP HELO failed: {$ehloResp}"];
            }
        }

        // 3. Upgrade to STARTTLS if configured
        if ($secure === 'tls') {
            $tlsResp = $sendCommand("STARTTLS");
            if (substr($tlsResp, 0, 3) !== '220') {
                fclose($socket);
                return ['success' => false, 'message' => "STARTTLS failed on {$host}: {$tlsResp}"];
            }

            // Enable TLS crypto
            $cryptoMethod = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            }
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }

            $cryptoOk = @stream_socket_enable_crypto($socket, true, $cryptoMethod);
            if (!$cryptoOk) {
                fclose($socket);
                return ['success' => false, 'message' => "Could not negotiate TLS encryption with {$host}."];
            }

            // Re-send EHLO after TLS handshake
            $ehloResp = $sendCommand("EHLO {$clientHost}");
            if (substr($ehloResp, 0, 3) !== '250') {
                fclose($socket);
                return ['success' => false, 'message' => "Post-TLS EHLO failed: {$ehloResp}"];
            }
        }

        // 4. Authenticate if username provided
        if (!empty($username)) {
            $authResp = $sendCommand("AUTH LOGIN");
            if (substr($authResp, 0, 3) !== '334') {
                fclose($socket);
                return ['success' => false, 'message' => "AUTH LOGIN not supported or rejected: {$authResp}"];
            }

            $userResp = $sendCommand(base64_encode($username));
            if (substr($userResp, 0, 3) !== '334') {
                fclose($socket);
                return ['success' => false, 'message' => "SMTP username rejected: {$userResp}"];
            }

            $passResp = $sendCommand(base64_encode($password));
            if (substr($passResp, 0, 3) !== '235') {
                fclose($socket);
                $isGmail = (strpos($host, 'gmail') !== false);
                $extraTip = $isGmail ? " (Note: For Gmail, you must use a 16-character App Password, not your regular Gmail account password. Turn on 2-Step Verification in Google Account -> Security -> App passwords to create one.)" : "";
                return [
                    'success' => false,
                    'message' => "SMTP authentication failed: {$passResp}{$extraTip}"
                ];
            }
        }

        // 5. MAIL FROM
        $mailFromResp = $sendCommand("MAIL FROM:<{$fromEmail}>");
        if (substr($mailFromResp, 0, 3) !== '250') {
            fclose($socket);
            return ['success' => false, 'message' => "MAIL FROM rejected: {$mailFromResp}"];
        }

        // 6. RCPT TO for each recipient
        $allRecipients = array_unique(array_merge($toRecipients, $ccRecipients));
        foreach ($allRecipients as $rcpt) {
            $rcptResp = $sendCommand("RCPT TO:<{$rcpt}>");
            if (substr($rcptResp, 0, 3) !== '250' && substr($rcptResp, 0, 3) !== '251') {
                fclose($socket);
                return ['success' => false, 'message' => "Recipient <{$rcpt}> was rejected by server: {$rcptResp}"];
            }
        }

        // 7. DATA command
        $dataResp = $sendCommand("DATA");
        if (substr($dataResp, 0, 3) !== '354') {
            fclose($socket);
            return ['success' => false, 'message' => "DATA command rejected: {$dataResp}"];
        }

        // 8. Assemble MIME Message
        $mime = self::buildMimeMessage($toRecipients, $ccRecipients, $fromEmail, $fromName, $subject, $htmlBody, $textBody, $attachments);

        // 9. Send MIME stream ending with "\r\n.\r\n"
        // Ensure single dots on new lines are escaped per RFC
        $mime = preg_replace('/^\./m', '..', $mime);
        fwrite($socket, $mime . "\r\n.\r\n");

        $sendResp = $readResponse();
        if (substr($sendResp, 0, 3) !== '250') {
            fclose($socket);
            return ['success' => false, 'message' => "Failed to deliver message content: {$sendResp}"];
        }

        // 10. QUIT
        $sendCommand("QUIT");
        fclose($socket);

        // Also save a record to sent_emails for auditing
        self::recordSentLog($toRecipients, $ccRecipients, $subject, count($attachments), 'smtp');

        return [
            'success' => true,
            'message' => 'Email sent successfully via SMTP!',
            'recipients' => $toRecipients,
            'mode' => 'smtp'
        ];
    }

    /**
     * Build standard RFC-compliant MIME message with attachments.
     */
    private static function buildMimeMessage(
        array $toRecipients,
        array $ccRecipients,
        string $fromEmail,
        string $fromName,
        string $subject,
        string $htmlBody,
        string $textBody,
        array $attachments
    ): string {
        $boundaryMixed = "----=_Part_Mixed_" . md5(uniqid((string)microtime(), true));
        $boundaryAlt   = "----=_Part_Alt_" . md5(uniqid((string)microtime(), true));

        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';

        $headers = [];
        $headers[] = "From: {$encodedFromName} <{$fromEmail}>";
        $headers[] = "Reply-To: <{$fromEmail}>";
        $headers[] = "To: " . implode(', ', array_map(fn($e) => "<{$e}>", $toRecipients));
        if (!empty($ccRecipients)) {
            $headers[] = "Cc: " . implode(', ', array_map(fn($e) => "<{$e}>", $ccRecipients));
        }
        $headers[] = "Subject: {$encodedSubject}";
        $headers[] = "Date: " . date('r');
        $headers[] = "Message-ID: <" . time() . '.' . bin2hex(random_bytes(8)) . "@" . (!empty($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'hospital.local') . ">";
        $headers[] = "X-Mailer: Hospital Billing System Mailer (PHP 8)";
        $headers[] = "MIME-Version: 1.0";

        if (empty($attachments)) {
            // Multipart Alternative (HTML + Text only)
            $headers[] = "Content-Type: multipart/alternative; boundary=\"{$boundaryAlt}\"";
            $message = implode("\r\n", $headers) . "\r\n\r\n";

            $message .= "--{$boundaryAlt}\r\n";
            $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
            $message .= $textBody . "\r\n\r\n";

            $message .= "--{$boundaryAlt}\r\n";
            $message .= "Content-Type: text/html; charset=UTF-8\r\n";
            $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
            $message .= $htmlBody . "\r\n\r\n";

            $message .= "--{$boundaryAlt}--\r\n";
            return $message;
        }

        // Multipart Mixed (Contains text/html + attachments)
        $headers[] = "Content-Type: multipart/mixed; boundary=\"{$boundaryMixed}\"";
        $message = implode("\r\n", $headers) . "\r\n\r\n";

        // Body alternative part
        $message .= "--{$boundaryMixed}\r\n";
        $message .= "Content-Type: multipart/alternative; boundary=\"{$boundaryAlt}\"\r\n\r\n";

        $message .= "--{$boundaryAlt}\r\n";
        $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $message .= $textBody . "\r\n\r\n";

        $message .= "--{$boundaryAlt}\r\n";
        $message .= "Content-Type: text/html; charset=UTF-8\r\n";
        $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $message .= $htmlBody . "\r\n\r\n";

        $message .= "--{$boundaryAlt}--\r\n\r\n";

        // Attachments
        foreach ($attachments as $att) {
            $name    = $att['name'] ?? 'attachment.xls';
            $content = $att['content'] ?? '';
            $type    = $att['type'] ?? 'application/octet-stream';

            $encodedName = '=?UTF-8?B?' . base64_encode($name) . '?=';

            $message .= "--{$boundaryMixed}\r\n";
            $message .= "Content-Type: {$type}; name=\"{$encodedName}\"\r\n";
            $message .= "Content-Transfer-Encoding: base64\r\n";
            $message .= "Content-Disposition: attachment; filename=\"{$encodedName}\"\r\n\r\n";
            $message .= chunk_split(base64_encode($content)) . "\r\n";
        }

        $message .= "--{$boundaryMixed}--\r\n";
        return $message;
    }

    /**
     * Send email via PHP native mail() function.
     */
    private static function sendViaPhpMail(
        array $toRecipients,
        array $ccRecipients,
        string $fromEmail,
        string $fromName,
        string $subject,
        string $htmlBody,
        string $textBody,
        array $attachments
    ): array {
        $toHeader = implode(', ', $toRecipients);
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $mime = self::buildMimeMessage($toRecipients, $ccRecipients, $fromEmail, $fromName, $subject, $htmlBody, $textBody, $attachments);

        // Separate headers and body for native mail()
        $parts = explode("\r\n\r\n", $mime, 2);
        $rawHeaders = $parts[0] ?? '';
        $rawBody    = $parts[1] ?? '';

        // Remove To: and Subject: from headers because mail() accepts them as separate arguments
        $headerLines = explode("\r\n", $rawHeaders);
        $filteredHeaders = [];
        foreach ($headerLines as $line) {
            if (stripos($line, 'To:') === 0 || stripos($line, 'Subject:') === 0) {
                continue;
            }
            $filteredHeaders[] = $line;
        }

        $headersStr = implode("\r\n", $filteredHeaders);
        $sent = @mail($toHeader, $encodedSubject, $rawBody, $headersStr);

        if (!$sent) {
            $err = error_get_last();
            return [
                'success' => false,
                'message' => 'PHP mail() function failed. ' . ($err['message'] ?? 'Please check your local mail configuration or use SMTP mode.')
            ];
        }

        self::recordSentLog($toRecipients, $ccRecipients, $subject, count($attachments), 'mail');
        return [
            'success' => true,
            'message' => 'Email dispatched via PHP mail() successfully.',
            'recipients' => $toRecipients,
            'mode' => 'mail'
        ];
    }

    /**
     * Local test mode: saves the email and attachments in /sent_emails/ directory.
     */
    private static function saveLocally(
        array $toRecipients,
        array $ccRecipients,
        string $fromEmail,
        string $fromName,
        string $subject,
        string $htmlBody,
        string $textBody,
        array $attachments,
        string $label = 'Saved Locally'
    ): array {
        $dir = __DIR__ . DIRECTORY_SEPARATOR . 'sent_emails';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }

        $timestamp = date('Ymd_His');
        $safeSubject = preg_replace('/[^a-zA-Z0-9_\-]/', '_', substr($subject, 0, 30));
        $emlFile = $dir . DIRECTORY_SEPARATOR . "email_{$timestamp}_{$safeSubject}.eml";

        $mime = self::buildMimeMessage($toRecipients, $ccRecipients, $fromEmail, $fromName, $subject, $htmlBody, $textBody, $attachments);
        @file_put_contents($emlFile, $mime);

        // Also save attached spreadsheets directly so user can open them directly from sent_emails
        $savedAttachments = [];
        foreach ($attachments as $att) {
            $attPath = $dir . DIRECTORY_SEPARATOR . "{$timestamp}_" . ($att['name'] ?? 'report.xls');
            @file_put_contents($attPath, $att['content'] ?? '');
            $savedAttachments[] = basename($attPath);
        }

        self::recordSentLog($toRecipients, $ccRecipients, $subject, count($attachments), 'save_only', [
            'eml_file' => basename($emlFile),
            'attachments' => $savedAttachments
        ]);

        return [
            'success' => true,
            'message' => "Email and attachment generated and saved locally to sent_emails/{$savedAttachments[0]} (Test Mode). To send to real inboxes, configure your SMTP credentials.",
            'recipients' => $toRecipients,
            'mode' => 'save_only',
            'saved_file' => basename($emlFile),
            'attachment_saved' => $savedAttachments[0] ?? ''
        ];
    }

    /**
     * Parse single or comma/semicolon separated email list.
     */
    public static function parseAddresses($input): array
    {
        if (is_array($input)) {
            $rawList = $input;
        } else {
            $rawList = preg_split('/[;,]/', (string)$input);
        }

        $valid = [];
        foreach ($rawList as $item) {
            $trimmed = trim((string)$item);
            if (empty($trimmed)) {
                continue;
            }
            // Match "Name <email@domain.com>" or "email@domain.com"
            if (preg_match('/<([^>]+)>/', $trimmed, $m)) {
                $email = trim($m[1]);
            } else {
                $email = $trimmed;
            }

            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $valid[] = $email;
            }
        }
        return array_values(array_unique($valid));
    }

    /**
     * Append to a lightweight sent log for verification and auditing.
     */
    private static function recordSentLog(array $to, array $cc, string $subject, int $attCount, string $mode, array $extra = []): void
    {
        $logFile = __DIR__ . DIRECTORY_SEPARATOR . 'sent_emails' . DIRECTORY_SEPARATOR . 'log.json';
        $dir = dirname($logFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }

        $entry = [
            'timestamp'  => date('Y-m-d H:i:s'),
            'user'       => $_SESSION['username'] ?? 'system',
            'to'         => $to,
            'cc'         => $cc,
            'subject'    => $subject,
            'attachment' => $attCount > 0,
            'mode'       => $mode,
            'extra'      => $extra
        ];

        $existing = [];
        if (file_exists($logFile)) {
            $raw = @file_get_contents($logFile);
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }

        array_unshift($existing, $entry);
        if (count($existing) > 100) {
            $existing = array_slice($existing, 0, 100);
        }
        @file_put_contents($logFile, json_encode($existing, JSON_PRETTY_PRINT));
    }
}
