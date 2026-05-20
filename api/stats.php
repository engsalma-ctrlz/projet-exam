<?php

header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../controllers/StatsController.php';

(new StatsController())->dashboard();
