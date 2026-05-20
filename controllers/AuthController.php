<?php

require_once __DIR__ . '/../core/Controller.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../models/User.php';

class AuthController extends Controller
{
    private $users;

    public function __construct()
    {
        $this->users = new User(getDB());
    }

    public function me()
    {
        $this->json(['success' => true, 'user' => currentUser()]);
    }

    public function login()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['success' => false, 'error' => 'Methode non autorisee.'], 405);
        }

        $data = $this->input();
        $email = isset($data['email']) ? strtolower(cleanString($data['email'], 255)) : '';
        $password = isset($data['password']) ? (string)$data['password'] : '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $this->json(['success' => false, 'error' => 'Email ou mot de passe invalide.'], 400);
        }

        $user = $this->users->findByEmail($email);
        if (!$user || !password_verify($password, $user['password'])) {
            $this->json(['success' => false, 'error' => 'Identifiants incorrects.'], 401);
        }

        loginUser($user);
        $this->json(['success' => true, 'user' => currentUser()]);
    }

    public function register()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['success' => false, 'error' => 'Methode non autorisee.'], 405);
        }

        $data = $this->input();
        $name = isset($data['name']) ? cleanString($data['name'], 150) : '';
        $email = isset($data['email']) ? strtolower(cleanString($data['email'], 255)) : '';
        $password = isset($data['password']) ? (string)$data['password'] : '';
        $role = isset($data['role']) ? cleanString($data['role'], 20) : 'participant';

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            $this->json(['success' => false, 'error' => 'Nom, email valide et mot de passe de 6 caracteres minimum requis.'], 400);
        }
        if (!in_array($role, ['participant', 'organizer'], true)) {
            $this->json(['success' => false, 'error' => 'Role invalide.'], 400);
        }

        try {
            $user = $this->users->create($name, $email, $password, $role);
            loginUser($user);
            $this->json(['success' => true, 'user' => currentUser()]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $this->json(['success' => false, 'error' => 'Cet email existe deja.'], 409);
            }
            error_log('[EventHub] AuthController::register ' . $e->getMessage());
            $this->json(['success' => false, 'error' => 'Creation du compte impossible.'], 500);
        }
    }

    public function logout()
    {
        logoutUser();
        $this->json(['success' => true]);
    }
}
