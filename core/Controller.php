<?php

require_once __DIR__ . '/../config/helpers.php';

abstract class Controller
{
    protected function json(array $payload, int $status = 200)
    {
        jsonResponse($payload, $status);
    }

    protected function input(): array
    {
        return readJsonBody();
    }
}
