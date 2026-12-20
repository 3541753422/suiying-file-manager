<?php
declare(strict_types=1);

final class Auth
{
    private string $configFile;

    public function __construct(string $dataDir)
    {
        $this->configFile = rtrim($dataDir, '/') . '/admin.json';
    }

    public function isConfigured(): bool
    {
        return is_file($this->configFile);
    }

    public function isLoggedIn(): bool
    {
        return !empty($_SESSION['user']);
    }

    public function user(): ?string
    {
        return isset($_SESSION['user']) ? (string)$_SESSION['user'] : null;
    }

    public function setup(string $username, string $password): ?string
    {
        if ($this->isConfigured()) {
            return '系统已完成初始化。';
        }
        $username = trim($username);
        if (!preg_match('/^[^\s\x00-\x1F]{2,20}$/u', $username)) {
            return '用户名需为 2-20 个字符，且不能包含空白。';
        }
        if (strlen($password) < 8) {
            return '密码至少需要 8 位。';
        }
        $dir = dirname($this->configFile);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            return '无法创建数据目录，请检查目录权限。';
        }
        $payload = json_encode([
            'username' => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'created_at' => date('c'),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            return '初始化失败，请重试。';
        }
        $handle = @fopen($this->configFile, 'x');
        if ($handle === false) {
            return '系统已完成初始化。';
        }
        fwrite($handle, $payload);
        fclose($handle);
        @chmod($this->configFile, 0600);
        return null;
    }

    public function login(string $username, string $password): ?string
    {
        if (!$this->isConfigured()) {
            return '系统尚未初始化。';
        }
        $lockUntil = (int)($_SESSION['_login_lock'] ?? 0);
        if ($lockUntil > time()) {
            return '尝试次数过多，请 ' . ($lockUntil - time()) . ' 秒后再试。';
        }
        $config = json_decode((string)@file_get_contents($this->configFile), true);
        $valid = is_array($config)
            && hash_equals((string)($config['username'] ?? ''), $username)
            && password_verify($password, (string)($config['password_hash'] ?? ''));
        if (!$valid) {
            $_SESSION['_login_fails'] = (int)($_SESSION['_login_fails'] ?? 0) + 1;
            if ($_SESSION['_login_fails'] >= 5) {
                $_SESSION['_login_lock'] = time() + 30;
                $_SESSION['_login_fails'] = 0;
            }
            return '用户名或密码错误。';
        }
        unset($_SESSION['_login_fails'], $_SESSION['_login_lock']);
        session_regenerate_id(true);
        $_SESSION['user'] = (string)$config['username'];
        return null;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}
