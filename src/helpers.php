<?php
declare(strict_types=1);

function app_config(?string $key = null): mixed
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/../config.php';
    }
    return $key === null ? $config : ($config[$key] ?? null);
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_size(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $value = (float)$bytes;
    foreach (['KB', 'MB', 'GB', 'TB'] as $unit) {
        $value /= 1024;
        if ($value < 1024 || $unit === 'TB') {
            return number_format($value, $value >= 100 ? 0 : 1) . ' ' . $unit;
        }
    }
    return $bytes . ' B';
}

function ini_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }
    $unit = strtolower($value[strlen($value) - 1]);
    $number = (int)$value;
    return match ($unit) {
        'g' => $number * 1024 ** 3,
        'm' => $number * 1024 ** 2,
        'k' => $number * 1024,
        default => $number,
    };
}

function upload_limit_bytes(): int
{
    $limits = [];
    foreach (['upload_max_filesize', 'post_max_size'] as $key) {
        $bytes = ini_bytes((string)ini_get($key));
        if ($bytes > 0) {
            $limits[] = $bytes;
        }
    }
    return $limits ? min($limits) : PHP_INT_MAX;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || $token === '') {
        $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > 0 && !$_POST && !$_FILES) {
            http_response_code(413);
            exit('提交的数据超过服务器限制，请检查 PHP 的 post_max_size 与 upload_max_filesize 配置。');
        }
    }
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('请求已过期，请刷新页面后重试。');
    }
}

function url(string $action = 'browse', array $params = []): string
{
    return 'index.php?' . http_build_query(array_merge(['action' => $action], $params));
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function flash(?string $message = null, string $type = 'success'): ?array
{
    if ($message !== null) {
        $_SESSION['_flash'] = ['message' => $message, 'type' => $type];
        return null;
    }
    $flash = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    return is_array($flash) ? $flash : null;
}

function render(string $view, array $data = []): void
{
    $flash = flash();
    if (!isset($data['flash'])) {
        $data['flash'] = $flash;
    }
    extract($data, EXTR_SKIP);
    ob_start();
    require __DIR__ . '/views/' . $view . '.php';
    $content = ob_get_clean();
    require __DIR__ . '/views/layout.php';
}

function sort_entries(array &$entries, string $sort, string $order): void
{
    $direction = $order === 'desc' ? -1 : 1;
    usort($entries, function (array $a, array $b) use ($sort, $direction): int {
        $cmp = match ($sort) {
            'size' => $a['size'] <=> $b['size'],
            'mtime' => $a['mtime'] <=> $b['mtime'],
            default => strnatcasecmp($a['name'], $b['name']),
        };
        if ($cmp === 0) {
            return strnatcasecmp($a['name'], $b['name']);
        }
        return $cmp * $direction;
    });
}

function build_breadcrumbs(string $path): array
{
    $crumbs = [];
    $current = '';
    foreach ($path === '' ? [] : explode('/', $path) as $segment) {
        $current = $current === '' ? $segment : $current . '/' . $segment;
        $crumbs[] = ['name' => $segment, 'path' => $current];
    }
    return $crumbs;
}

function parent_rel(string $path): string
{
    if ($path === '') {
        return '';
    }
    $parent = dirname($path);
    return $parent === '.' ? '' : $parent;
}

function safe_rel(FileManager $fm, string $value): string
{
    try {
        return $fm->normalize($value);
    } catch (RuntimeException) {
        return '';
    }
}

function is_editable(string $name): bool
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return in_array($ext, [
        'txt', 'md', 'markdown', 'json', 'xml', 'yaml', 'yml', 'ini', 'conf', 'cfg', 'env',
        'log', 'csv', 'tsv', 'js', 'mjs', 'cjs', 'ts', 'jsx', 'tsx', 'css', 'scss', 'less',
        'html', 'htm', 'php', 'py', 'java', 'c', 'h', 'cpp', 'hpp', 'cs', 'go', 'rs', 'rb',
        'sh', 'bash', 'zsh', 'sql', 'toml', 'vue', 'svelte', 'lock', 'bat', 'ps1', 'gitignore',
    ], true);
}

function is_image(string $name): bool
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'avif', 'ico'], true);
}
