<?php

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../pdf/report.php';

class AlertMailer
{
    public static function sendCapacityAlert(PDO $pdo, array $event, string $level = 'warning'): bool
    {
        $eventId = (int)$event['id'];
        $eventModel = new Event($pdo);

        $isFullAlert = $level === 'full';
        $locked = $isFullAlert ? $eventModel->lockFullAlert($eventId) : $eventModel->lockAlert($eventId);
        if (!$locked) {
            return false;
        }

        $registered = isset($event['registered_count']) ? (int)$event['registered_count'] : (int)$event['registered'];
        $capacity = (int)$event['capacity'];
        $fillPct = $capacity > 0 ? (int)round($registered / $capacity * 100) : 0;
        $available = max(0, $capacity - $registered);

        $alertTitle = $isFullAlert ? 'Capacite atteinte : evenement complet' : 'Seuil 80% atteint';
        $html = self::renderHtml($event, $alertTitle, $fillPct, $registered, $capacity, $available);

        $reportPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'report_event_' . $eventId . '_' . uniqid() . '.pdf';
        generateReportPDF($pdo, $eventId, 'F', $reportPath);

        try {
            $mail = createMailer();
            $mail->addAddress($event['organizer_email']);
            $mail->Subject = ($isFullAlert ? 'Evenement complet - ' : 'Alerte capacite - ') . $event['title'];
            $mail->Body = $html;
            $mail->AltBody = strip_tags($html);
            $mail->addAttachment($reportPath, 'rapport_event_' . $eventId . '.pdf');
            $mail->send();
            @unlink($reportPath);
            logMailSuccess($pdo, 'capacity_alert', $event['organizer_email'], $eventId);
            return true;
        } catch (Exception $e) {
            $isFullAlert ? $eventModel->unlockFullAlert($eventId) : $eventModel->unlockAlert($eventId);
            @unlink($reportPath);
            logMailError($pdo, 'capacity_alert', $event['organizer_email'], $e->getMessage(), $eventId);
            return false;
        }
    }

    private static function renderHtml(array $event, string $alertTitle, int $fillPct, int $registered, int $capacity, int $available): string
    {
        return '<h1>' . e($alertTitle) . '</h1>'
            . '<p>Bonjour,</p>'
            . '<p>Votre evenement <strong>' . e($event['title']) . '</strong> est a <strong>' . $fillPct . '%</strong> de sa capacite.</p>'
            . '<ul>'
            . '<li>Inscrits : ' . $registered . '</li>'
            . '<li>Capacite : ' . $capacity . '</li>'
            . '<li>Places restantes : ' . $available . '</li>'
            . '</ul>'
            . '<p>Le rapport PDF actualise de l evenement est joint a cet email.</p>'
            . '<p><a href="' . e(baseUrl() . '/index.html#dashboard') . '">Voir le dashboard</a></p>';
    }
}
