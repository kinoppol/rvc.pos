<?php
namespace App\Core;

use PDO;

/** จัดการล็อกอิน/เซสชันผู้ใช้ */
final class Auth
{
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public static function attempt(PDO $pdo, string $username, string $password): bool
    {
        $stmt = $pdo->prepare('SELECT u.*, b.name AS branch_name
            FROM users u LEFT JOIN branches b ON b.id = u.branch_id
            WHERE u.username = ? AND u.is_active = 1 LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return false;
        }
        self::start();
        session_regenerate_id(true);
        $_SESSION['uid']         = (int)$user['id'];
        $_SESSION['username']    = $user['username'];
        $_SESSION['full_name']   = $user['full_name'];
        $_SESSION['role']        = $user['role'];
        $_SESSION['branch_id']   = $user['branch_id'];
        $_SESSION['branch_name'] = $user['branch_name'];
        return true;
    }

    public static function check(): bool
    {
        self::start();
        return !empty($_SESSION['uid']);
    }

    public static function user(): ?array
    {
        self::start();
        return empty($_SESSION['uid']) ? null : [
            'id'          => $_SESSION['uid'],
            'username'    => $_SESSION['username'] ?? '',
            'full_name'   => $_SESSION['full_name'] ?? '',
            'role'        => $_SESSION['role'] ?? '',
            'branch_id'   => $_SESSION['branch_id'] ?? null,
            'branch_name' => $_SESSION['branch_name'] ?? '',
        ];
    }

    public static function require(): void
    {
        if (!self::check()) {
            header('Location: login.php');
            exit;
        }
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        session_destroy();
    }
}
