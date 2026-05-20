<?php

class Stats
{
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function dashboard(): array
    {
        $perEvent = $this->pdo->query(
            'SELECT e.id, e.title, e.capacity, e.category,
                    COUNT(r.id) AS registered,
                    (e.capacity - COUNT(r.id)) AS available,
                    ROUND(COUNT(r.id) / e.capacity * 100) AS fill_pct,
                    IF(COUNT(r.id) >= e.capacity, 1, 0) AS is_full
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
             GROUP BY e.id, e.title, e.capacity, e.category
             ORDER BY e.event_date ASC'
        )->fetchAll();

        $summary = [
            'total_events' => count($perEvent),
            'total_registered' => 0,
            'new_last_24h' => 0,
            'avg_fill_pct' => 0,
            'alert_count' => 0,
        ];
        $fillTotal = 0;
        foreach ($perEvent as &$event) {
            $event['registered'] = (int)$event['registered'];
            $event['capacity'] = (int)$event['capacity'];
            $event['available'] = (int)$event['available'];
            $event['fill_pct'] = (int)$event['fill_pct'];
            $event['is_full'] = (bool)$event['is_full'];
            $summary['total_registered'] += $event['registered'];
            $summary['alert_count'] += $event['fill_pct'] >= 80 ? 1 : 0;
            $fillTotal += $event['fill_pct'];
        }
        unset($event);

        $summary['avg_fill_pct'] = $perEvent ? (int)round($fillTotal / count($perEvent)) : 0;
        $summary['new_last_24h'] = (int)$this->pdo
            ->query('SELECT COUNT(*) FROM registrations WHERE registered_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)')
            ->fetchColumn();

        $top3 = $perEvent;
        usort($top3, function ($a, $b) {
            return $b['fill_pct'] <=> $a['fill_pct'];
        });
        $top3 = array_slice($top3, 0, 3);

        $rawDays = [];
        foreach ($this->pdo->query(
            'SELECT DATE(registered_at) AS day, COUNT(*) AS count
             FROM registrations
             WHERE registered_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             GROUP BY DATE(registered_at)
             ORDER BY day ASC'
        )->fetchAll() as $row) {
            $rawDays[$row['day']] = (int)$row['count'];
        }

        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime('-' . $i . ' day'));
            $days[] = ['day' => $day, 'count' => $rawDays[$day] ?? 0];
        }

        return [
            'summary' => $summary,
            'top3' => $top3,
            'per_event' => $perEvent,
            'registrations_by_day' => $days,
        ];
    }
}
