<?php

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

$token = isset($_GET['token']) ? trim((string)$_GET['token']) : '';
if ($token === '') {
    http_response_code(400);
    echo 'Token manquant.';
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare('DELETE FROM registrations WHERE token = :token');
$stmt->execute([':token' => $token]);

echo $stmt->rowCount() ? 'Desinscription confirmee.' : 'Inscription introuvable ou deja annulee.';
