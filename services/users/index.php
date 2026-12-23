<?php
// USERS service: accounts and login. Owns users_db.
require __DIR__ . '/../lib.php';

switch (route()) {
    case 'GET /health':
        query('SELECT 1');
        respond(['status' => 'ok']);

    case 'POST /api/users/register':
        $in = input();
        $name = text($in, 'name');
        $email = strtolower(text($in, 'email'));
        $password = text($in, 'password');
        if ($name === '' || strlen($name) > 80 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            respond(['error' => 'Enter a name, a valid email and a password of 8+ characters'], 400);
        }
        try {
            query('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)',
                  [$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) respond(['error' => 'Email already registered'], 409);
            throw $e;
        }
        respond(['message' => 'Account created, you can log in'], 201);

    case 'POST /api/users/login':
        $in = input();
        $user = query('SELECT id, name, email, password_hash FROM users WHERE email = ?',
                      [strtolower(text($in, 'email'))])->get_result()->fetch_assoc();
        if (!$user || !password_verify(text($in, 'password'), $user['password_hash'])) {
            respond(['error' => 'Wrong email or password'], 401);
        }
        respond(['token' => makeToken((int) $user['id'], $user['email']), 'name' => $user['name']]);

    case 'GET /internal/users':          // used by the wallet service only
        requireInternal();
        $user = query('SELECT id, email FROM users WHERE email = ?',
                      [strtolower($_GET['email'] ?? '')])->get_result()->fetch_assoc();
        $user ? respond($user) : respond(['error' => 'User not found'], 404);

    default:
        respond(['error' => 'Not found'], 404);
}
