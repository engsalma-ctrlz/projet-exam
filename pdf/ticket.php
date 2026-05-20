<?php

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/SimplePdf.php';

function generateTicketPDF(PDO $pdo, int $registrationId, string $token, string $output = 'D', string $filePath = '')
{
    $stmt = $pdo->prepare(
        'SELECT r.id, r.event_id, r.name, r.email, r.token, r.registered_at,
                e.title, e.event_date, e.location, e.category, e.capacity,
                COUNT(reg2.id) AS registered_count
         FROM registrations r
         JOIN events e ON e.id = r.event_id
         LEFT JOIN registrations reg2 ON reg2.event_id = e.id
         WHERE r.id = :id AND r.token = :token
         GROUP BY r.id, r.event_id, r.name, r.email, r.token, r.registered_at,
                  e.title, e.event_date, e.location, e.category, e.capacity'
    );
    $stmt->execute([':id' => $registrationId, ':token' => $token]);
    $data = $stmt->fetch();
    if (!$data) {
        if ($output === 'D') {
            http_response_code(404);
            echo 'Inscription introuvable ou token invalide.';
            return null;
        }
        throw new RuntimeException('Inscription introuvable.');
    }

    $qrData = $data['event_id'] . '|' . $data['id'] . '|' . $data['token'];
    $unsubscribe = baseUrl() . '/events/unsubscribe.php?token=' . urlencode($data['token']);

    $pdf = new SimplePdf();
    $pdf->addPage();
    $pdf->rect(0, 0, 595, 70, colorForPdf($data['category']));
    $pdf->text(40, 35, 'EventHub Pro - TICKET #' . str_pad((string)$data['id'], 5, '0', STR_PAD_LEFT), 20);
    $pdf->text(40, 105, $data['title'], 18);
    $pdf->text(40, 145, 'Participant : ' . $data['name'], 13);
    $pdf->text(40, 168, 'Email : ' . $data['email'], 13);
    $pdf->text(40, 205, 'Date : ' . formatDateFr($data['event_date']), 13);
    $pdf->text(40, 228, 'Lieu : ' . $data['location'], 13);
    $pdf->text(40, 265, 'Categorie : ' . strtoupper($data['category']), 12);
    $pdf->text(40, 288, 'Inscrit le : ' . formatDateFr($data['registered_at']), 12);
    $pdf->line(40, 325, 555, 325);
    $pdf->text(380, 145, 'QR verification', 12);
    $pdf->rect(380, 165, 118, 118, '15 31 61');
    $pdf->rect(395, 180, 20, 20, '255 255 255');
    $pdf->rect(448, 180, 20, 20, '255 255 255');
    $pdf->rect(395, 235, 20, 20, '255 255 255');
    $pdf->text(365, 305, $qrData, 8);
    $pdf->text(40, 360, 'Element creatif : Pass numerique nominatif avec code de validation unique.', 12);
    $pdf->text(40, 400, 'Desinscription : ' . $unsubscribe, 9);
    $pdf->text(40, 760, 'A presenter a l entree. Genere par EventHub Pro.', 10);

    $name = 'ticket_' . $registrationId . '.pdf';
    return $pdf->output($output, $filePath, $name);
}

function colorForPdf(string $category): string
{
    $map = [
        'tech' => '37 99 235',
        'design' => '124 58 237',
        'business' => '234 88 12',
        'science' => '22 163 74',
    ];
    return $map[$category] ?? '15 31 61';
}

if (php_sapi_name() !== 'cli' && isset($_GET['registration_id'], $_GET['token'])) {
    generateTicketPDF(getDB(), (int)$_GET['registration_id'], (string)$_GET['token'], 'D');
}
