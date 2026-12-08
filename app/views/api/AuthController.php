<?php
declare(strict_types=1);

namespace App\Controllers\Api;

final class AuthController
{
    public function login(): void
    {
        $data = apiBody();
        $identifier = trim((string) ($data['email'] ?? $_POST['email'] ?? ''));
        $password = (string) ($data['password'] ?? $_POST['password'] ?? '');

        if ($identifier === '' || $password === '') {
            apiJson(400, ['ok' => false, 'error' => 'Email and password are required.']);
        }

        $stmt = db()->prepare(
            'SELECT * FROM users WHERE email = :email OR student_number = :number LIMIT 1'
        );
        $stmt->execute([':email' => $identifier, ':number' => $identifier]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            apiJson(401, ['ok' => false, 'error' => 'Invalid credentials.']);
        }

        $_SESSION['auth_user'] = [
            'id'                => (int) $user['id'],
            'name'              => $user['name'],
            'email'             => $user['email'],
            'student_number'    => $user['student_number'],
            'role'              => $user['role'],
            'course'            => $user['course'] ?? null,
            'organization'      => $user['organization'] ?? null,
            'organization_role' => $user['organization_role'] ?? null,
        ];

        apiJson(200, [
            'ok' => true,
            'user' => $_SESSION['auth_user'],
        ]);
    }

    public function register(): void
    {
        $data = apiBody();
        $name = trim((string) ($data['name'] ?? $_POST['name'] ?? ''));
        $email = trim((string) ($data['email'] ?? $_POST['email'] ?? ''));
        $number = trim((string) ($data['student_number'] ?? $_POST['student_number'] ?? ''));
        $password = (string) ($data['password'] ?? $_POST['password'] ?? '');
        $confirm = (string) ($data['password_confirmation'] ?? $_POST['password_confirmation'] ?? '');
        $role = (string) ($data['role'] ?? $_POST['role'] ?? 'student');
        $role = in_array($role, ['student', 'admin'], true) ? $role : 'student';

        if ($name === '' || $email === '' || $number === '' || $password === '') {
            apiJson(400, ['ok' => false, 'error' => 'All fields are required.']);
        }

        if ($password !== $confirm) {
            apiJson(400, ['ok' => false, 'error' => 'Passwords do not match.']);
        }

        $check = db()->prepare(
            'SELECT id FROM users WHERE email = :email OR student_number = :number LIMIT 1'
        );
        $check->execute([':email' => $email, ':number' => $number]);

        if ($check->fetch()) {
            apiJson(409, ['ok' => false, 'error' => 'An account with that email or student number already exists.']);
        }

        $stmt = db()->prepare(
            'INSERT INTO users (name, email, student_number, role, password_hash)
             VALUES (:name, :email, :number, :role, :hash)'
        );
        $stmt->execute([
            ':name'   => $name,
            ':email'  => $email,
            ':number' => $number,
            ':role'   => $role,
            ':hash'   => password_hash($password, PASSWORD_DEFAULT),
        ]);

        apiJson(201, ['ok' => true, 'message' => 'Account created. You can now log in.']);
    }

    public function logout(): void
    {
        session_destroy();
        apiJson(200, ['ok' => true, 'message' => 'Logged out.']);
    }
}
