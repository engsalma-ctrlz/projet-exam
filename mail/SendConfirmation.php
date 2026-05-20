<?php

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../pdf/ticket.php';

class SendConfirmation
{
    public static function send(PDO $pdo, array $event, string $name, string $email, string $token, int $registrationId): bool
    {
        $template = __DIR__ . '/templates/confirmation.html';
        $html = is_file($template) ? file_get_contents($template) : self::fallbackTemplate();
        $ticketLink = baseUrl() . '/pdf/ticket.php?registration_id=' . $registrationId . '&token=' . urlencode($token);
        $unsubscribeLink = baseUrl() . '/events/unsubscribe.php?token=' . urlencode($token);

        $html = str_replace(
            ['{{PARTICIPANT_NAME}}', '{{EVENT_TITLE}}', '{{EVENT_DATE}}', '{{EVENT_LOCATION}}', '{{TICKET_LINK}}', '{{UNSUBSCRIBE_LINK}}', '{{YEAR}}'],
            [e($name), e($event['title']), e(formatDateFr($event['event_date'])), e($event['location']), e($ticketLink), e($unsubscribeLink), date('Y')],
            $html
        );

        $ticketPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ticket_' . $registrationId . '_' . uniqid() . '.pdf';
        generateTicketPDF($pdo, $registrationId, $token, 'F', $ticketPath);

        try {
            $mail = createMailer();
            $mail->addAddress($email, $name);
            $mail->Subject = 'Votre inscription - ' . $event['title'];
            $mail->Body = $html;
            $mail->AltBody = strip_tags($html);
            $mail->addAttachment($ticketPath, 'ticket_' . $registrationId . '.pdf');
            $mail->send();
            @unlink($ticketPath);
            logMailSuccess($pdo, 'confirmation', $email, (int)$event['id']);
            return true;
        } catch (Exception $e) {
            @unlink($ticketPath);
            logMailError($pdo, 'confirmation', $email, $e->getMessage(), (int)$event['id']);
            return false;
        }
    }

    private static function fallbackTemplate(): string
    {
        return '<h1>Inscription confirmee</h1><p>Bonjour {{PARTICIPANT_NAME}}, votre inscription a {{EVENT_TITLE}} est confirmee.</p><p><a href="{{TICKET_LINK}}">Ticket PDF</a></p>';
    }
}
