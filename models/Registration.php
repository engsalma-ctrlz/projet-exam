<?php

class Registration
{
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function exists(int $eventId, string $email): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM registrations WHERE event_id = :event_id AND email = :email');
        $stmt->execute([':event_id' => $eventId, ':email' => $email]);
        return (bool)$stmt->fetch();
    }

    public function create(int $eventId, string $name, string $email, string $token): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO registrations (event_id, name, email, token, registered_at)
             VALUES (:event_id, :name, :email, :token, NOW())'
        );
        $stmt->execute([
            ':event_id' => $eventId,
            ':name' => $name,
            ':email' => $email,
            ':token' => $token,
        ]);
        return (int)$this->pdo->lastInsertId();
    }
}
