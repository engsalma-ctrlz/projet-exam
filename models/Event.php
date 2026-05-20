<?php

class Event
{
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function categoryExists(string $slug): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM categories WHERE slug = :slug');
        $stmt->execute([':slug' => $slug]);
        return (bool)$stmt->fetch();
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO events
             (title, description, event_date, location, capacity, category, organizer_email, organizer_id, created_at)
             VALUES
             (:title, :description, :event_date, :location, :capacity, :category, :organizer_email, :organizer_id, NOW())'
        );
        $stmt->execute([
            ':title' => $data['title'],
            ':description' => $data['description'],
            ':event_date' => $data['date'],
            ':location' => $data['location'],
            ':capacity' => $data['capacity'],
            ':category' => $data['category'],
            ':organizer_email' => $data['organizer_email'],
            ':organizer_id' => $data['organizer_id'],
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    public function search(array $filters): array
    {
        $conditions = [];
        $having = [];
        $bindings = [];

        if ($filters['keyword'] !== '') {
            $conditions[] = '(e.title LIKE :keyword OR e.description LIKE :keyword OR e.location LIKE :keyword)';
            $bindings[':keyword'] = '%' . $filters['keyword'] . '%';
        }
        if ($filters['category'] !== '') {
            $conditions[] = 'e.category = :category';
            $bindings[':category'] = $filters['category'];
        }
        if ($filters['date_from'] !== '' && strtotime($filters['date_from'])) {
            $conditions[] = 'e.event_date >= :date_from';
            $bindings[':date_from'] = date('Y-m-d 00:00:00', strtotime($filters['date_from']));
        }
        if ($filters['date_to'] !== '' && strtotime($filters['date_to'])) {
            $conditions[] = 'e.event_date <= :date_to';
            $bindings[':date_to'] = date('Y-m-d 23:59:59', strtotime($filters['date_to']));
        }
        if ($filters['tab'] === 'upcoming') {
            $conditions[] = 'e.event_date >= NOW()';
        }
        if ($filters['has_places'] || $filters['tab'] === 'upcoming') {
            $having[] = 'available_places > 0';
        }
        if ($filters['tab'] === 'full') {
            $having[] = 'available_places <= 0';
        }

        $whereSql = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $havingSql = $having ? ' HAVING ' . implode(' AND ', $having) : '';
        $fromSql = ' FROM events e LEFT JOIN registrations r ON r.event_id = e.id' . $whereSql;

        $countSql = 'SELECT COUNT(*) FROM (
            SELECT e.id, (e.capacity - COUNT(r.id)) AS available_places
            ' . $fromSql . '
            GROUP BY e.id, e.capacity
            ' . $havingSql . '
        ) filtered_events';

        $countStmt = $this->pdo->prepare($countSql);
        foreach ($bindings as $key => $value) {
            $countStmt->bindValue($key, $value);
        }
        $countStmt->execute();
        $total = (int)$countStmt->fetchColumn();

        $sql = 'SELECT e.id, e.title, e.description, e.event_date, e.location, e.capacity,
                       e.category, e.organizer_email, c.color_primary,
                       COUNT(r.id) AS registered_count,
                       (e.capacity - COUNT(r.id)) AS available_places,
                       ROUND(COUNT(r.id) / e.capacity * 100) AS fill_percentage
                FROM events e
                LEFT JOIN registrations r ON r.event_id = e.id
                LEFT JOIN categories c ON c.slug = e.category'
                . $whereSql .
                ' GROUP BY e.id, e.title, e.description, e.event_date, e.location, e.capacity,
                          e.category, e.organizer_email, c.color_primary'
                . $havingSql .
                ' ORDER BY e.event_date ASC
                  LIMIT :limit OFFSET :offset';

        $stmt = $this->pdo->prepare($sql);
        foreach ($bindings as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $filters['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($filters['page'] - 1) * $filters['per_page'], PDO::PARAM_INT);
        $stmt->execute();

        return ['events' => $stmt->fetchAll(), 'total' => $total];
    }

    public function findWithRegistrationCountForUpdate(int $eventId)
    {
        $stmt = $this->pdo->prepare(
            'SELECT e.*, COUNT(r.id) AS registered_count
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
             WHERE e.id = :id
             GROUP BY e.id
             FOR UPDATE'
        );
        $stmt->execute([':id' => $eventId]);
        return $stmt->fetch();
    }

    public function lockAlert(int $eventId): bool
    {
        $stmt = $this->pdo->prepare('UPDATE events SET alert_sent = 1 WHERE id = :id AND alert_sent = 0');
        $stmt->execute([':id' => $eventId]);
        return $stmt->rowCount() > 0;
    }

    public function lockFullAlert(int $eventId): bool
    {
        $stmt = $this->pdo->prepare('UPDATE events SET full_alert_sent = 1 WHERE id = :id AND full_alert_sent = 0');
        $stmt->execute([':id' => $eventId]);
        return $stmt->rowCount() > 0;
    }

    public function unlockAlert(int $eventId)
    {
        $this->pdo->prepare('UPDATE events SET alert_sent = 0 WHERE id = :id')->execute([':id' => $eventId]);
    }

    public function unlockFullAlert(int $eventId)
    {
        $this->pdo->prepare('UPDATE events SET full_alert_sent = 0 WHERE id = :id')->execute([':id' => $eventId]);
    }
}
