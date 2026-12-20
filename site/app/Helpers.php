<?php
declare(strict_types=1);

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function json_out(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function format_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', ' ') . ' МБ';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0, ',', ' ') . ' КБ';
    }
    return $bytes . ' Б';
}

function settings_all(bool $refresh = false): array
{
    static $cache = null;

    if ($cache === null || $refresh) {
        $cache = [];
        try {
            foreach (Db::fetchAll('SELECT setting_key, setting_value FROM settings') as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }

    return $cache;
}

function setting(string $key, ?string $default = null): ?string
{
    $all = settings_all();
    if (array_key_exists($key, $all) && $all[$key] !== null) {
        return (string)$all[$key];
    }
    return $default;
}

function setting_set(string $key, string $value): void
{
    Db::exec(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
        [$key, $value]
    );
    settings_all(true);
}

/**
 * Значения настроек сайта по умолчанию (если ключа нет в таблице settings).
 */
function site_defaults(): array
{
    return [
        'site_title'    => 'Фотоархивариус',
        'site_logo'     => 'АРХИВ',
        'hero_title'    => 'Мой фотоархив',
        'hero_subtitle' => 'Семья, дети и внуки, путешествия и друзья. Снимаю всё вокруг себя уже больше пятидесяти лет.',
        'hero_position' => 'center center',
    ];
}

/**
 * Настройка сайта с подстановкой значения по умолчанию.
 */
function site_setting(string $key): string
{
    $value = setting($key);
    if ($value === null || $value === '') {
        return site_defaults()[$key] ?? '';
    }
    return $value;
}

function flash(string $type, string $message): void
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_get(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($items) ? $items : [];
}
