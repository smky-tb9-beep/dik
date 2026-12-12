<?php
/**
 * Sends a plain-text email. SMTP when MAIL_HOST is configured (or $host is given), otherwise appends to MAIL_LOG.
 * Never throws: returns false and logs the reason, so a mail outage can't break a page.
 */
function send_mail(string $to, string $subject, string $text, ?string $host = null): bool
{
    $host = $host ?? MAIL_HOST;
    if ($host === '') {
        $dir = dirname(MAIL_LOG);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        return (bool)file_put_contents(MAIL_LOG, "To: $to\nSubject: $subject\nDate: " . date('c') . "\n\n$text\n-----\n", FILE_APPEND | LOCK_EX);
    }
    try {
        $m = new PHPMailer\PHPMailer\PHPMailer(true);
        $m->isSMTP();
        $m->Host = $host;
        $m->Port = MAIL_PORT;
        $m->SMTPAuth = MAIL_USER !== '';
        $m->Username = MAIL_USER;
        $m->Password = MAIL_PASS;
        $m->SMTPSecure = MAIL_PORT === 465 ? 'ssl' : 'tls';
        $m->Timeout = 10;
        $m->CharSet = 'UTF-8';
        $m->setFrom(MAIL_FROM, t('D.I. Khan Directory'));
        $m->addAddress($to);
        $m->Subject = $subject;
        $m->Body = $text;
        return $m->send();
    } catch (Throwable $e) {
        error_log('send_mail failed: ' . $e->getMessage());
        return false;
    }
}
