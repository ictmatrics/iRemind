<?php

declare(strict_types=1);

namespace IRemind\Config;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $driver = strtolower((string) Env::get('DB_CONNECTION', 'sqlite'));
        $baseDir = dirname(__DIR__, 2);

        if ($driver === 'mysql') {
            $host = (string) Env::get('DB_HOST', '127.0.0.1');
            $port = (string) Env::get('DB_PORT', '3306');
            $name = (string) Env::get('DB_NAME', 'iremind');
            $user = (string) Env::get('DB_USER', 'root');
            $pass = (string) Env::get('DB_PASS', '');

            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
            try {
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
            } catch (PDOException $e) {
                throw new RuntimeException('MySQL connection failed: ' . $e->getMessage(), 0, $e);
            }
            self::$pdo = $pdo;
            return self::$pdo;
        }

        $relPath = (string) Env::get('DB_SQLITE_PATH', 'storage/iremind.sqlite');
        $fullPath = str_starts_with($relPath, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $relPath) === 1
            ? $relPath
            : $baseDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relPath);

        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $isNew = !is_file($fullPath) || filesize($fullPath) === 0;

        try {
            $pdo = new PDO('sqlite:' . $fullPath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON;');
            $pdo->exec('PRAGMA journal_mode = WAL;');
        } catch (PDOException $e) {
            throw new RuntimeException('SQLite connection failed: ' . $e->getMessage(), 0, $e);
        }

        self::$pdo = $pdo;

        if ($isNew) {
            self::migrateSqlite($pdo, $baseDir . DIRECTORY_SEPARATOR . 'Schema.sql');
        }

        return self::$pdo;
    }

    public static function resetForTesting(): void
    {
        self::$pdo = null;
    }

    private static function migrateSqlite(PDO $pdo, string $schemaPath): void
    {
        if (!is_file($schemaPath)) {
            throw new RuntimeException('Schema.sql not found at: ' . $schemaPath);
        }
        $sql = file_get_contents($schemaPath);
        if ($sql === false) {
            throw new RuntimeException('Unable to read Schema.sql');
        }
        $pdo->exec($sql);
    }
}
