<?php

function jsonResponse(array $payload, int $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function cleanString($value, int $max = 255): string
{
    $value = trim((string)$value);
    $value = preg_replace('/\s+/u', ' ', $value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function baseUrl(): string
{
    $https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if ($dir === '.' || $dir === '/') {
        $dir = '';
    }
    $root = preg_replace('#/(api|events|pdf|mail)$#', '', $dir);
    return $scheme . '://' . $host . ($root ? $root : '');
}

function formatDateFr(string $date): string
{
    $ts = strtotime($date);
    return $ts ? date('d/m/Y H:i', $ts) : $date;
}

function ensureDir(string $dir)
{
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
}
