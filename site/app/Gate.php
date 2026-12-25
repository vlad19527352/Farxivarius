<?php
declare(strict_types=1);

/**
 * Режим «сайт закрыт»: посетители попадают в архив только по общему коду,
 * который владелец сообщает сам по другим каналам.
 *
 * Настройки в таблице settings:
 *   site_closed = '1'  — сайт закрыт для посетителей;
 *   gate_hash          — password_hash кода доступа (сам код в БД не хранится).
 *
 * Админка (/admin/…) закрытию не подлежит: у неё свой вход по логину и паролю.
 */
final class Gate
{
    public static function isClosed(): bool
    {
        return (string)(setting('site_closed') ?? '0') === '1';
    }

    public static function hasAccess(): bool
    {
        if (Auth::check()) {
            return true;
        }
        $hash = (string)(setting('gate_hash') ?? '');
        $session = $_SESSION['gate_hash'] ?? '';
        return $hash !== '' && is_string($session) && $session !== '' && hash_equals($hash, $session);
    }

    /**
     * Проверить код и запомнить доступ в текущей сессии.
     * В сессии храним сам хеш: после смены кода старые доступы сгорают.
     */
    public static function unlock(string $code): bool
    {
        $hash = (string)(setting('gate_hash') ?? '');
        if ($hash === '' || $code === '') {
            return false;
        }
        if (!password_verify($code, $hash)) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['gate_hash'] = $hash;
        return true;
    }

    public static function isAdminArea(): bool
    {
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        return strpos($script, '/admin/') !== false;
    }

    /**
     * Точка входа: вызывается из bootstrap.php на каждом запросе.
     * Если сайт закрыт и доступа нет — показывает форму ввода кода (или 403 для API).
     */
    public static function enforce(): void
    {
        // CLI-скрипты (импорт, обслуживание) не блокируем
        if (PHP_SAPI === 'cli') {
            return;
        }
        if (!self::isClosed() || self::hasAccess() || self::isAdminArea()) {
            return;
        }

        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $isApi = (basename($script) === 'api.php');
        $error = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gate_code'])) {
            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
            if (self::tooManyAttempts($ip)) {
                $error = 'Слишком много попыток ввода. Попробуйте через 15 минут.';
            } elseif (!Csrf::check()) {
                $error = 'Сессия устарела — обновите страницу и попробуйте снова.';
            } elseif (self::unlock(trim((string)$_POST['gate_code']))) {
                self::clearAttempts($ip);
                redirect((string)($_SERVER['REQUEST_URI'] ?? '/'));
            } else {
                self::logAttempt($ip);
                $error = 'Неверный код доступа.';
            }
        }

        if ($isApi) {
            json_out(['ok' => false, 'error' => 'Сайт закрыт: нужен код доступа.'], 403);
        }

        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
        require APP_ROOT . '/app/views/gate.php';
        exit;
    }

    public static function tooManyAttempts(string $ip, int $max = 10, int $minutes = 15): bool
    {
        $minutes = max(1, $minutes);
        try {
            $row = Db::fetch(
                "SELECT COUNT(*) AS c FROM gate_attempts WHERE ip = ? AND attempted_at > (NOW() - INTERVAL {$minutes} MINUTE)",
                [$ip]
            );
            return $row && (int)$row['c'] >= $max;
        } catch (Throwable $e) {
            // Таблицы gate_attempts ещё нет — просто не ограничиваем попытки
            return false;
        }
    }

    public static function logAttempt(string $ip): void
    {
        try {
            Db::exec('INSERT INTO gate_attempts (ip) VALUES (?)', [$ip]);
        } catch (Throwable $e) {
            error_log('Gate: ' . $e->getMessage());
        }
    }

    public static function clearAttempts(string $ip): void
    {
        try {
            Db::exec('DELETE FROM gate_attempts WHERE ip = ?', [$ip]);
        } catch (Throwable $e) {
            // не критично
        }
    }
}
