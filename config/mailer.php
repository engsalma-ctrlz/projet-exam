<?php

define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'salmarbib@gmail.com');
define('SMTP_PASS', 'swzd xwfy orhe dejd');
define('SMTP_FROM_NAME', 'EventHub Pro - ENSA Marrakech');
define('SMTP_ENCRYPTION', getenv('EVENTHUB_SMTP_ENCRYPTION') ?: 'tls');

$composerAutoload = __DIR__ . '/../vendor/autoload.php';
$phpMailerBase = __DIR__ . '/../lib/PHPMailer/src';

if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} elseif (is_file($phpMailerBase . '/PHPMailer.php')) {
    require_once $phpMailerBase . '/PHPMailer.php';
    require_once $phpMailerBase . '/SMTP.php';
    require_once $phpMailerBase . '/Exception.php';
}

function createMailer()
{
    if (class_exists('PHPMailer\\PHPMailer\\PHPMailer') && SMTP_HOST && SMTP_USER) {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        $mail->SMTPSecure = SMTP_ENCRYPTION;
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
        $mail->isHTML(true);
        return $mail;
    }

    return new EventHubFallbackMailer();
}

class EventHubFallbackMailer
{
    public $Subject = '';
    public $Body = '';
    public $AltBody = '';
    private $addresses = [];
    private $attachments = [];

    public function addAddress($email, $name = '')
    {
        $this->addresses[] = trim($name . ' <' . $email . '>');
    }

    public function addAttachment($path, $name = '')
    {
        $this->attachments[] = [
            'path' => $path,
            'name' => $name ?: basename($path),
        ];
    }

    public function send(): bool
    {
        $dir = __DIR__ . '/../mail/outbox';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $content = "To: " . implode(', ', $this->addresses) . "\n";
        $content .= "Subject: " . $this->Subject . "\n";
        $attachmentNames = [];
        foreach ($this->attachments as $attachment) {
            $attachmentNames[] = $attachment['name'];
            if (is_file($attachment['path'])) {
                copy($attachment['path'], $dir . DIRECTORY_SEPARATOR . $attachment['name']);
            }
        }
        $content .= "Attachments: " . implode(', ', $attachmentNames) . "\n\n";
        $content .= $this->Body ?: $this->AltBody;
        file_put_contents($dir . '/mail_' . date('Ymd_His') . '_' . uniqid() . '.html', $content);
        return true;
    }
}

function logMailError(PDO $pdo, string $type, string $to, string $error, $eventId = null)
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at)
             VALUES (:type, :recipient, :event_id, :error, NOW())'
        );
        $stmt->execute([
            ':type' => $type,
            ':recipient' => $to,
            ':event_id' => $eventId,
            ':error' => $error,
        ]);
    } catch (PDOException $e) {
        error_log('[EventHub] logMailError failed: ' . $e->getMessage());
    }
}

function logMailSuccess(PDO $pdo, string $type, string $to, $eventId = null)
{
    logMailError($pdo, $type, $to, '', $eventId);
}
