<?php
namespace App\Core;

use PDO;
use PDOException;

/** ตัวห่อ PDO แบบ singleton สำหรับ MariaDB */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connect(array $db): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'], (int)($db['port'] ?? 3306), $db['name'], $db['charset'] ?? 'utf8mb4'
        );
        self::$pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        return self::$pdo;
    }

    /** เชื่อมต่อโดยไม่ระบุ database (ใช้ตอนติดตั้งเพื่อ CREATE DATABASE) */
    public static function connectServer(array $db): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=%s',
            $db['host'], (int)($db['port'] ?? 3306), $db['charset'] ?? 'utf8mb4');
        return new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }
}
