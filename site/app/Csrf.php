<?php
declare(strict_types=1);

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="csrf" value="' . e(self::token()) . '">';
    }

    public static function check(): bool
    {
        $token = $_POST['csrf'] ?? '';
        return is_string($token) && $token !== '' && hash_equals(self::token(), $token);
    }

    public static function require(): void
    {
        if (!self::check()) {
            http_response_code(403);
            exit('Ошибка проверки CSRF-токена');
        }
    }
}
