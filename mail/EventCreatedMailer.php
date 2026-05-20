<?php

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../pdf/report.php';

class EventCreatedMailer
{
    public static function send(PDO $pdo, int $eventId, array $event): bool
    {
        $reportPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'event_created_report_' . $eventId . '_' . uniqid() . '.pdf';
        generateReportPDF($pdo, $eventId, 'F', $reportPath);

        $html = '<h2>Evenement cree avec succes</h2>'
            . '<p>Votre evenement <strong>' . e($event['title']) . '</strong> a bien ete cree sur EventHub Pro.</p>'
            . '<p><strong>Date :</strong> ' . e(formatDateFr($event['date'])) . '</p>'
            . '<p><strong>Lieu :</strong> ' . e($event['location']) . '</p>'
            . '<p><strong>Capacite :</strong> ' . (int)$event['capacity'] . ' participant(s)</p>'
            . '<p>Le rapport PDF initial de l evenement est joint a cet email.</p>';

        try {
            $mail = createMailer();
            $mail->addAddress($event['organizer_email']);
            $mail->Subject = 'EventHub Pro - Evenement cree : ' . $event['title'];
            $mail->Body = $html;
            $mail->AltBody = strip_tags($html);
            $mail->addAttachment($reportPath, 'rapport_event_' . $eventId . '.pdf');
            $mail->send();
            @unlink($reportPath);
            logMailSuccess($pdo, 'other', $event['organizer_email'], $eventId);
            return true;
        } catch (Exception $e) {
            @unlink($reportPath);
            logMailError($pdo, 'other', $event['organizer_email'], $e->getMessage(), $eventId);
            return false;
        }
    }
}
