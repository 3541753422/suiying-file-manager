<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/Auth.php';
require __DIR__ . '/../src/FileManager.php';

set_exception_handler(function (Throwable $e): void {
    error_log('[suiying] ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    exit('服务器内部错误，请稍后重试。');
});

date_default_timezone_set((string)app_config('timezone'));

session_name((string)app_config('session_name'));
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

$auth = new Auth((string)app_config('data_dir'));
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = (string)($_POST['action'] ?? $_GET['action'] ?? 'browse');

if ($action === 'setup') {
    if ($auth->isConfigured()) {
        redirect(url('login'));
    }
    $error = null;
    $username = '';
    if ($method === 'POST') {
        verify_csrf();
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm'] ?? '');
        if ($password !== $confirm) {
            $error = '两次输入的密码不一致。';
        } else {
            $error = $auth->setup($username, $password);
            if ($error === null) {
                flash('初始化完成，请使用刚设置的账号登录。');
                redirect(url('login'));
            }
            if ($auth->isConfigured()) {
                flash($error, 'error');
                redirect(url('login'));
            }
        }
    }
    render('setup', [
        'showNav' => false,
        'bodyClass' => 'auth-page',
        'pageTitle' => '初始化 · ' . app_config('name'),
        'error' => $error,
        'username' => $username,
    ]);
    exit;
}

if ($action === 'login') {
    if ($auth->isLoggedIn()) {
        redirect(url());
    }
    $error = null;
    $username = '';
    if ($method === 'POST') {
        verify_csrf();
        $username = trim((string)($_POST['username'] ?? ''));
        $error = $auth->login($username, (string)($_POST['password'] ?? ''));
        if ($error === null) {
            flash('欢迎回来，' . $auth->user() . '。');
            redirect(url());
        }
    }
    render('login', [
        'showNav' => false,
        'bodyClass' => 'auth-page',
        'pageTitle' => '登录 · ' . app_config('name'),
        'error' => $error,
        'username' => $username,
    ]);
    exit;
}

if (!$auth->isConfigured()) {
    redirect(url('setup'));
}

if (!$auth->isLoggedIn()) {
    redirect(url('login'));
}

if ($action === 'logout') {
    if ($method !== 'POST') {
        redirect(url());
    }
    verify_csrf();
    $auth->logout();
    redirect(url('login'));
}

$fm = new FileManager((string)app_config('storage_dir'));
$maxEditBytes = (int)app_config('max_edit_kb') * 1024;

switch ($action) {
    case 'browse':
        $sort = (string)($_GET['sort'] ?? 'name');
        if (!in_array($sort, ['name', 'size', 'mtime'], true)) {
            $sort = 'name';
        }
        $order = strtolower((string)($_GET['order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $query = trim((string)($_GET['q'] ?? ''));
        try {
            $path = $fm->normalize((string)($_GET['path'] ?? ''));
            if ($query !== '') {
                $found = $fm->search($path, $query);
                $dirs = array_values(array_filter($found, fn(array $item): bool => $item['is_dir']));
                $files = array_values(array_filter($found, fn(array $item): bool => !$item['is_dir']));
            } else {
                $listing = $fm->listDir($path);
                $dirs = $listing['dirs'];
                $files = $listing['files'];
            }
            sort_entries($dirs, $sort, $order);
            sort_entries($files, $sort, $order);
            render('browse', [
                'pageTitle' => ($path === '' ? '根目录' : $path) . ' · ' . app_config('name'),
                'showNav' => true,
                'bodyClass' => '',
                'currentUser' => $auth->user(),
                'path' => $path,
                'parent' => $path === '' ? null : parent_rel($path),
                'breadcrumbs' => build_breadcrumbs($path),
                'dirs' => $dirs,
                'files' => $files,
                'query' => $query,
                'sort' => $sort,
                'order' => $order,
                'uploadMax' => format_size(upload_limit_bytes()),
            ]);
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
            redirect(url());
        }
        break;

    case 'edit':
        $path = safe_rel($fm, (string)($_GET['path'] ?? ''));
        try {
            if ($path === '') {
                throw new RuntimeException('文件不存在。');
            }
            $file = $fm->resolve($path);
            if (!is_file($file)) {
                throw new RuntimeException('文件不存在。');
            }
            $content = $fm->readText($path, $maxEditBytes);
            render('edit', [
                'pageTitle' => basename($path) . ' · ' . app_config('name'),
                'showNav' => true,
                'bodyClass' => '',
                'currentUser' => $auth->user(),
                'path' => $path,
                'content' => $content,
                'size' => (int)filesize($file),
                'backDir' => parent_rel($path),
            ]);
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
            redirect(url('browse', ['path' => parent_rel($path)]));
        }
        break;

    case 'upload':
        if ($method !== 'POST') {
            redirect(url());
        }
        verify_csrf();
        $rawPath = (string)($_GET['path'] ?? '');
        try {
            $path = $fm->normalize($rawPath);
            $files = $_FILES['files'] ?? null;
            if (!is_array($files) || !is_array($files['name'] ?? null)) {
                throw new RuntimeException('请选择要上传的文件。');
            }
            $saved = 0;
            $errors = [];
            $count = count($files['name']);
            for ($i = 0; $i < $count; $i++) {
                $file = [
                    'name' => $files['name'][$i] ?? '',
                    'tmp_name' => $files['tmp_name'][$i] ?? '',
                    'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $files['size'][$i] ?? 0,
                ];
                if ((int)$file['error'] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                try {
                    $name = $fm->upload($path, $file);
                    if ($name !== '') {
                        $saved++;
                    }
                } catch (RuntimeException $e) {
                    $displayName = basename(str_replace('\\', '/', (string)$file['name']));
                    $errors[] = ($displayName !== '' ? $displayName : '文件') . '：' . $e->getMessage();
                }
            }
            if ($saved > 0 && !$errors) {
                flash('已上传 ' . $saved . ' 个文件。');
            } elseif ($saved > 0) {
                flash('已上传 ' . $saved . ' 个文件，部分失败：' . implode('；', $errors), 'error');
            } elseif ($errors) {
                flash('上传失败：' . implode('；', $errors), 'error');
            } else {
                flash('没有选择文件。', 'error');
            }
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
        }
        redirect(url('browse', ['path' => safe_rel($fm, $rawPath)]));
        break;

    case 'create_folder':
        if ($method !== 'POST') {
            redirect(url());
        }
        verify_csrf();
        $rawPath = (string)($_GET['path'] ?? '');
        try {
            $created = $fm->createFolder($rawPath, (string)($_POST['name'] ?? ''));
            flash('已创建文件夹「' . basename($created) . '」。');
            redirect(url('browse', ['path' => $created]));
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
        }
        redirect(url('browse', ['path' => safe_rel($fm, $rawPath)]));
        break;

    case 'create_file':
        if ($method !== 'POST') {
            redirect(url());
        }
        verify_csrf();
        $rawPath = (string)($_GET['path'] ?? '');
        try {
            $created = $fm->createFile($rawPath, (string)($_POST['name'] ?? ''));
            redirect(url('edit', ['path' => $created]));
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
        }
        redirect(url('browse', ['path' => safe_rel($fm, $rawPath)]));
        break;

    case 'save':
        if ($method !== 'POST') {
            redirect(url());
        }
        verify_csrf();
        $path = safe_rel($fm, (string)($_POST['path'] ?? ''));
        try {
            if ($path === '') {
                throw new RuntimeException('文件不存在。');
            }
            $fm->saveText($path, (string)($_POST['content'] ?? ''), $maxEditBytes);
            flash('已保存。');
            redirect(url('edit', ['path' => $path]));
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
        }
        if ($path !== '' && is_editable($path)) {
            redirect(url('edit', ['path' => $path]));
        }
        redirect(url('browse', ['path' => parent_rel($path)]));
        break;

    case 'rename':
        if ($method !== 'POST') {
            redirect(url());
        }
        verify_csrf();
        $back = safe_rel($fm, (string)($_POST['back'] ?? ''));
        try {
            $fm->rename((string)($_POST['path'] ?? ''), (string)($_POST['name'] ?? ''));
            flash('已重命名。');
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
        }
        redirect(url('browse', ['path' => $back]));
        break;

    case 'delete':
        if ($method !== 'POST') {
            redirect(url());
        }
        verify_csrf();
        $back = safe_rel($fm, (string)($_POST['back'] ?? ''));
        $paths = $_POST['paths'] ?? [];
        if (!is_array($paths)) {
            $paths = [];
        }
        if (isset($_POST['path'])) {
            $paths[] = (string)$_POST['path'];
        }
        $paths = array_values(array_unique(array_filter(array_map('strval', $paths), fn(string $p): bool => $p !== '')));
        try {
            $deleted = 0;
            foreach ($paths as $p) {
                $fm->delete($p);
                $deleted++;
            }
            if ($deleted > 0) {
                flash('已删除 ' . $deleted . ' 项。');
            } else {
                flash('未选择要删除的项目。', 'error');
            }
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
        }
        redirect(url('browse', ['path' => $back]));
        break;

    case 'download':
        try {
            $path = $fm->normalize((string)($_GET['path'] ?? ''));
            if ($path === '') {
                throw new RuntimeException('文件不存在。');
            }
            $file = $fm->resolve($path);
            if (!is_file($file)) {
                throw new RuntimeException('文件不存在。');
            }
            $inline = !empty($_GET['inline']);
            $name = basename($file);
            $size = (int)filesize($file);
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream';
            $serveInline = false;
            if ($inline) {
                if (in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/avif', 'application/pdf'], true)) {
                    $serveInline = true;
                } elseif (is_editable($name)) {
                    $mime = 'text/plain; charset=UTF-8';
                    $serveInline = true;
                }
            }
            if (!$serveInline) {
                $mime = 'application/octet-stream';
            }
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: ' . $mime);
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . $size);
            header('Content-Disposition: ' . ($serveInline ? 'inline' : 'attachment')
                . '; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
            header('Cache-Control: private, max-age=0, must-revalidate');
            $handle = @fopen($file, 'rb');
            if ($handle !== false) {
                fpassthru($handle);
                fclose($handle);
            }
            exit;
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
            redirect(url());
        }
        break;

    default:
        http_response_code(404);
        render('notfound', [
            'pageTitle' => '页面不存在 · ' . app_config('name'),
            'showNav' => true,
            'bodyClass' => '',
            'currentUser' => $auth->user(),
        ]);
        break;
}
