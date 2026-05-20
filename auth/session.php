<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function currentUser()
{
    if (empty($_SESSION['user'])) {
        return null;
    }
    return $_SESSION['user'];
}

function loginUser(array $user)
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int)$user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];
}

function logoutUser()
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function requireRole(string $role)
{
    $user = currentUser();
    if (!$user || $user['role'] !== $role) {
        jsonResponse(['success' => false, 'error' => 'Acces reserve aux ' . $role . 's.'], 403);
    }
    return $user;
}
