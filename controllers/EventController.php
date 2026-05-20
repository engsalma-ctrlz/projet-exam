<?php

require_once __DIR__ . '/../core/Controller.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Registration.php';
require_once __DIR__ . '/../mail/SendConfirmation.php';
require_once __DIR__ . '/../mail/AlertMailer.php';
require_once __DIR__ . '/../mail/EventCreatedMailer.php';

class EventController extends Controller
{
    private $pdo;
    private $events;
    private $registrations;

    public function __construct()
    {
        $this->pdo = getDB();
        $this->events = new Event($this->pdo);
        $this->registrations = new Registration($this->pdo);
    }

    public function index()
    {
        $params = $_SERVER['REQUEST_METHOD'] === 'POST' ? $this->input() : $_GET;
        $filters = [
            'keyword' => isset($params['keyword']) ? cleanString($params['keyword'], 100) : '',
            'category' => isset($params['category']) ? cleanString($params['category'], 50) : '',
            'date_from' => isset($params['date_from']) ? cleanString($params['date_from'], 20) : '',
            'date_to' => isset($params['date_to']) ? cleanString($params['date_to'], 20) : '',
            'has_places' => !empty($params['has_places']),
            'tab' => isset($params['tab']) ? cleanString($params['tab'], 20) : 'all',
            'page' => isset($params['page']) ? max(1, (int)$params['page']) : 1,
            'per_page' => isset($params['per_page']) ? min(24, max(1, (int)$params['per_page'])) : 6,
        ];

        $result = $this->events->search($filters);
        $this->json([
            'success' => true,
            'data' => $result['events'],
            'meta' => [
                'total' => $result['total'],
                'page' => $filters['page'],
                'per_page' => $filters['per_page'],
                'pages' => (int)ceil($result['total'] / $filters['per_page']),
            ],
        ]);
    }

    public function create()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['success' => false, 'error' => 'Methode non autorisee.'], 405);
        }

        $user = requireRole('organizer');
        $data = $this->input();
        $required = ['title', 'description', 'date', 'location', 'capacity', 'category', 'organizer_email'];
        foreach ($required as $field) {
            if (!isset($data[$field]) || trim((string)$data[$field]) === '') {
                $this->json(['success' => false, 'error' => "Champ obligatoire manquant : $field"], 400);
            }
        }

        $payload = [
            'title' => cleanString($data['title'], 255),
            'description' => trim((string)$data['description']),
            'date' => trim((string)$data['date']),
            'location' => cleanString($data['location'], 255),
            'capacity' => (int)$data['capacity'],
            'category' => cleanString($data['category'], 50),
            'organizer_email' => strtolower(cleanString($data['organizer_email'], 255)),
            'organizer_id' => (int)$user['id'],
        ];

        if (!filter_var($payload['organizer_email'], FILTER_VALIDATE_EMAIL)) {
            $this->json(['success' => false, 'error' => 'Email organisateur invalide.'], 400);
        }
        if ($payload['capacity'] < 1) {
            $this->json(['success' => false, 'error' => 'La capacite doit etre superieure a 0.'], 400);
        }
        $ts = strtotime($payload['date']);
        if (!$ts) {
            $this->json(['success' => false, 'error' => 'Date invalide.'], 400);
        }
        $payload['date'] = date('Y-m-d H:i:s', $ts);
        if (!$this->events->categoryExists($payload['category'])) {
            $this->json(['success' => false, 'error' => 'Categorie inconnue.'], 400);
        }

        $id = $this->events->create($payload);
        $mailSent = EventCreatedMailer::send($this->pdo, $id, $payload);
        $this->json([
            'success' => true,
            'event_id' => $id,
            'mail_sent' => $mailSent,
            'mail_recipient' => $payload['organizer_email'],
            'message' => $mailSent
                ? 'Evenement cree avec succes. Email et rapport envoyes a l organisateur.'
                : 'Evenement cree avec succes. Email non envoye, verifiez la configuration SMTP ou mail/outbox.'
        ]);
    }

    public function register()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['success' => false, 'error' => 'Methode non autorisee.'], 405);
        }

        $data = $this->input();
        $eventId = isset($data['event_id']) ? (int)$data['event_id'] : 0;
        $name = isset($data['name']) ? cleanString($data['name'], 150) : '';
        $email = isset($data['email']) ? strtolower(cleanString($data['email'], 255)) : '';

        if ($eventId < 1 || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->json(['success' => false, 'error' => 'Donnees manquantes ou invalides.'], 400);
        }

        try {
            $this->pdo->beginTransaction();
            $event = $this->events->findWithRegistrationCountForUpdate($eventId);
            if (!$event) {
                $this->pdo->rollBack();
                $this->json(['success' => false, 'error' => 'Evenement introuvable.'], 404);
            }
            if ((int)$event['registered_count'] >= (int)$event['capacity']) {
                $this->pdo->rollBack();
                $this->json(['success' => false, 'error' => 'Evenement complet.', 'full' => true], 409);
            }
            if ($this->registrations->exists($eventId, $email)) {
                $this->pdo->rollBack();
                $this->json(['success' => false, 'error' => 'Vous etes deja inscrit a cet evenement.'], 409);
            }

            $token = bin2hex(random_bytes(32));
            $registrationId = $this->registrations->create($eventId, $name, $email, $token);
            $newCount = (int)$event['registered_count'] + 1;
            $capacityPct = (int)round($newCount / (int)$event['capacity'] * 100);
            $isFull = $newCount >= (int)$event['capacity'];
            $this->pdo->commit();

            $event['registered_count'] = $newCount;
            $confirmationSent = SendConfirmation::send($this->pdo, $event, $name, $email, $token, $registrationId);
            $alertType = null;
            $alertSent = false;
            if ($isFull) {
                $alertType = 'full';
                $alertSent = AlertMailer::sendCapacityAlert($this->pdo, $event, 'full');
            } elseif ($capacityPct >= 80) {
                $alertType = 'warning';
                $alertSent = AlertMailer::sendCapacityAlert($this->pdo, $event, 'warning');
            }

            $this->json([
                'success' => true,
                'registration_id' => $registrationId,
                'token' => $token,
                'registered_count' => $newCount,
                'capacity' => (int)$event['capacity'],
                'available_places' => max(0, (int)$event['capacity'] - $newCount),
                'capacity_pct' => $capacityPct,
                'is_full' => $isFull,
                'alert_sent' => $alertSent,
                'alert_type' => $alertType,
                'alert_recipient' => $event['organizer_email'],
                'confirmation_sent' => $confirmationSent,
                'ticket_url' => baseUrl() . '/pdf/ticket.php?registration_id=' . $registrationId . '&token=' . urlencode($token),
            ]);
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[EventHub] EventController::register ' . $e->getMessage());
            $this->json(['success' => false, 'error' => 'Erreur serveur.'], 500);
        }
    }
}
