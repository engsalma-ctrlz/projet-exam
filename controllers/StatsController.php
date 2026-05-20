<?php

require_once __DIR__ . '/../core/Controller.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../models/Stats.php';

class StatsController extends Controller
{
    public function dashboard()
    {
        requireRole('organizer');
        $stats = (new Stats(getDB()))->dashboard();
        $this->json([
            'success' => true,
            'generated_at' => date('Y-m-d H:i:s'),
            'summary' => $stats['summary'],
            'top3' => $stats['top3'],
            'per_event' => $stats['per_event'],
            'registrations_by_day' => $stats['registrations_by_day'],
        ]);
    }
}
