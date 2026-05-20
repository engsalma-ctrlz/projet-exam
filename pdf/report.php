<?php

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/SimplePdf.php';

function generateReportPDF(PDO $pdo, int $eventId, string $output = 'D', string $filePath = '')
{
    $stmt = $pdo->prepare(
        'SELECT e.*, COUNT(r.id) AS registered_count,
                (e.capacity - COUNT(r.id)) AS available_places,
                ROUND(COUNT(r.id) / e.capacity * 100) AS fill_pct
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE e.id = :id
         GROUP BY e.id'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();
    if (!$event) {
        throw new RuntimeException('Evenement introuvable.');
    }

    $stmt = $pdo->prepare('SELECT id, name, email, registered_at FROM registrations WHERE event_id = :id ORDER BY name ASC');
    $stmt->execute([':id' => $eventId]);
    $registrations = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        'SELECT DATE(registered_at) AS day, COUNT(*) AS count
         FROM registrations
         WHERE event_id = :id AND registered_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
         GROUP BY DATE(registered_at)
         ORDER BY day ASC'
    );
    $stmt->execute([':id' => $eventId]);
    $raw = [];
    foreach ($stmt->fetchAll() as $row) {
        $raw[$row['day']] = (int)$row['count'];
    }
    $stats = [];
    for ($i = 6; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime('-' . $i . ' day'));
        $stats[] = ['day' => $day, 'count' => $raw[$day] ?? 0];
    }

    $pdf = new SimplePdf();
    addHeader($pdf, $event, 1);
    $pdf->text(45, 115, 'Resume executif', 20);
    $pdf->text(45, 160, 'Evenement : ' . $event['title'], 13);
    $pdf->text(45, 185, 'Date : ' . formatDateFr($event['event_date']), 13);
    $pdf->text(45, 210, 'Lieu : ' . $event['location'], 13);
    $pdf->text(45, 235, 'Organisateur : ' . $event['organizer_email'], 13);
    $pdf->text(45, 285, 'Capacite : ' . $event['capacity'], 14);
    $pdf->text(45, 315, 'Inscrits : ' . $event['registered_count'], 14);
    $pdf->text(45, 345, 'Places disponibles : ' . $event['available_places'], 14);
    $pdf->text(45, 375, 'Taux de remplissage : ' . $event['fill_pct'] . '%', 14);
    $pdf->text(45, 430, 'Rapport genere le : ' . date('d/m/Y H:i'), 11);
    addFooter($pdf, 1);

    addHeader($pdf, $event, 2);
    $pdf->text(45, 115, 'Liste des inscrits', 20);
    $y = 155;
    $pdf->text(45, $y, 'No', 10);
    $pdf->text(90, $y, 'Nom', 10);
    $pdf->text(260, $y, 'Email', 10);
    $pdf->text(440, $y, 'Inscription', 10);
    $pdf->line(45, $y + 15, 550, $y + 15);
    $y += 38;
    $page = 2;
    foreach ($registrations as $i => $reg) {
        if ($y > 740) {
            addFooter($pdf, $page);
            $page++;
            addHeader($pdf, $event, $page);
            $y = 120;
        }
        $pdf->text(45, $y, (string)($i + 1), 9);
        $pdf->text(90, $y, $reg['name'], 9);
        $pdf->text(260, $y, $reg['email'], 9);
        $pdf->text(440, $y, formatDateFr($reg['registered_at']), 9);
        $y += 24;
    }
    if (!$registrations) {
        $pdf->text(45, $y, 'Aucun inscrit pour le moment.', 11);
    }
    addFooter($pdf, $page);

    addHeader($pdf, $event, $page + 1);
    $pdf->text(45, 115, 'Statistiques visuelles - 7 derniers jours', 18);
    $originX = 65;
    $originY = 640;
    $chartH = 320;
    $barW = 45;
    $max = 1;
    foreach ($stats as $row) {
        $max = max($max, $row['count']);
    }
    $pdf->line($originX, $originY, 545, $originY);
    $pdf->line($originX, $originY, $originX, $originY - $chartH);
    foreach ($stats as $i => $row) {
        $barH = ($row['count'] / $max) * $chartH;
        $x = $originX + 20 + ($i * 65);
        $pdf->rect($x, $originY - $barH, $barW, $barH, '37 99 235');
        $pdf->text($x + 14, $originY - $barH - 18, (string)$row['count'], 10);
        $pdf->text($x + 3, $originY + 18, date('d/m', strtotime($row['day'])), 9);
    }
    $pdf->text(45, 720, 'Axes : X = jours, Y = nombre d inscriptions.', 10);
    addFooter($pdf, $page + 1);

    return $pdf->output($output, $filePath, 'rapport_event_' . $eventId . '.pdf');
}

function addHeader(SimplePdf $pdf, array $event, int $page)
{
    $pdf->addPage();
    $pdf->rect(0, 0, 595, 70, '15 31 61');
    $pdf->text(40, 35, 'EventHub Pro - Rapport organisateur', 18);
    $pdf->text(40, 82, $event['title'], 11);
}

function addFooter(SimplePdf $pdf, int $page)
{
    $pdf->line(40, 785, 555, 785);
    $pdf->text(40, 805, 'Genere le ' . date('d/m/Y H:i'), 9);
    $pdf->text(500, 805, 'Page ' . $page, 9);
}

if (php_sapi_name() !== 'cli' && isset($_GET['event_id'])) {
    generateReportPDF(getDB(), (int)$_GET['event_id'], 'D');
}
