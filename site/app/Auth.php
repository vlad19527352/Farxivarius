<?php
declare(strict_types=1);

final class Auth
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_name('fotoarhiv');
        session_start();
    }

    public static function check(): bool
    {
        return !empty($_SESSION['admin_id']);
    }

    public static function id(): ?int
    {
        return isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null;
    }

    public static function login(string $login, string $password): bool
    {
        $row = Db::fetch('SELECT id, password_hash FROM admins WHERE login = ?', [$login]);
        if (!$row) {
            return false;
        }
        if (!password_verify($password, (string)$row['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$row['id'];
        $_SESSION['admin_login'] = $login;
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $p['path'] ?? '/',
                $p['domain'] ?? '',
                (bool)($p['secure'] ?? false),
                (bool)($p['httponly'] ?? true)
            );
        }

        session_destroy();
    }

    public static function require(): void
    {
        if (!self::check()) {
            redirect('/admin/login.php');
        }
    }

    public static function tooManyAttempts(string $ip, int $max = 10, int $minutes = 15): bool
    {
        $minutes = max(1, $minutes);
        $row = Db::fetch(
            "SELECT COUNT(*) AS c FROM login_attempts WHERE ip = ? AND attempted_at > (NOW() - INTERVAL {$minutes} MINUTE)",
            [$ip]
        );
        return $row && (int)$row['c'] >= $max;
    }

    public static function logAttempt(string $ip): void
    {
        Db::exec('INSERT INTO login_attempts (ip) VALUES (?)', [$ip]);
    }

    public static function clearAttempts(string $ip): void
    {
        Db::exec('DELETE FROM login_attempts WHERE ip = ?', [$ip]);
    }
}
