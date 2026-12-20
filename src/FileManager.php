<?php
declare(strict_types=1);

final class FileManager
{
    private string $root;

    public function __construct(string $root)
    {
        if (!is_dir($root) && !mkdir($root, 0755, true) && !is_dir($root)) {
            throw new RuntimeException('无法创建存储目录，请检查目录权限。');
        }
        $real = realpath($root);
        if ($real === false) {
            throw new RuntimeException('存储目录不可用。');
        }
        $this->root = rtrim($real, '/');
    }

    public function root(): string
    {
        return $this->root;
    }

    public function normalize(string $relative): string
    {
        $relative = str_replace('\\', '/', $relative);
        if (str_contains($relative, "\0")) {
            throw new RuntimeException('非法路径。');
        }
        $segments = [];
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                throw new RuntimeException('非法路径。');
            }
            $segments[] = $segment;
        }
        return implode('/', $segments);
    }

    public function resolve(string $relative, bool $allowMissing = false): string
    {
        $relative = $this->normalize($relative);
        if ($relative === '') {
            return $this->root;
        }
        $path = $this->root . '/' . $relative;
        if (file_exists($path) || is_link($path)) {
            $real = realpath($path);
            // realpath 与拼接路径不一致说明路径中含符号链接，直接拒绝以避免逃逸与误操作
            if ($real === false || !$this->isInsideRoot($real) || $real !== $path) {
                throw new RuntimeException('非法路径。');
            }
            return $path;
        }
        if (!$allowMissing) {
            throw new RuntimeException('文件或目录不存在。');
        }
        $parent = realpath(dirname($path));
        if ($parent === false || !$this->isInsideRoot($parent) || !is_dir($parent)) {
            throw new RuntimeException('目标目录不存在。');
        }
        return $parent . '/' . basename($path);
    }

    private function isInsideRoot(string $path): bool
    {
        return $path === $this->root || str_starts_with($path, $this->root . '/');
    }

    public function listDir(string $relative): array
    {
        $relative = $this->normalize($relative);
        $dir = $this->resolve($relative);
        if (!is_dir($dir)) {
            throw new RuntimeException('目录不存在。');
        }
        $entries = @scandir($dir);
        if ($entries === false) {
            throw new RuntimeException('无法读取目录。');
        }
        $dirs = [];
        $files = [];
        foreach ($entries as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $full = $dir . '/' . $name;
            if (is_link($full)) {
                continue;
            }
            $stat = @stat($full);
            if ($stat === false) {
                continue;
            }
            $isDir = is_dir($full);
            $entry = [
                'name' => $name,
                'path' => $relative === '' ? $name : $relative . '/' . $name,
                'is_dir' => $isDir,
                'size' => $isDir ? 0 : (int)$stat['size'],
                'mtime' => (int)$stat['mtime'],
                'ext' => $isDir ? '' : strtolower(pathinfo($name, PATHINFO_EXTENSION)),
            ];
            if ($isDir) {
                $dirs[] = $entry;
            } else {
                $files[] = $entry;
            }
        }
        return ['path' => $relative, 'dirs' => $dirs, 'files' => $files];
    }

    public function search(string $relative, string $query, int $limit = 200): array
    {
        $relative = $this->normalize($relative);
        $dir = $this->resolve($relative);
        if (!is_dir($dir)) {
            throw new RuntimeException('目录不存在。');
        }
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        $needle = mb_strtolower($query, 'UTF-8');
        $results = [];
        $this->walk($dir, $relative, $needle, $results, $limit);
        return $results;
    }

    private function walk(string $dir, string $relative, string $needle, array &$results, int $limit): void
    {
        if (count($results) >= $limit) {
            return;
        }
        $entries = @scandir($dir);
        if ($entries === false) {
            return;
        }
        foreach ($entries as $name) {
            if ($name === '.' || $name === '..' || count($results) >= $limit) {
                continue;
            }
            $full = $dir . '/' . $name;
            if (is_link($full)) {
                continue;
            }
            $isDir = is_dir($full);
            $stat = @stat($full);
            if ($stat === false) {
                continue;
            }
            $rel = $relative === '' ? $name : $relative . '/' . $name;
            if (str_contains(mb_strtolower($name, 'UTF-8'), $needle)) {
                $results[] = [
                    'name' => $name,
                    'path' => $rel,
                    'is_dir' => $isDir,
                    'size' => $isDir ? 0 : (int)$stat['size'],
                    'mtime' => (int)$stat['mtime'],
                    'ext' => $isDir ? '' : strtolower(pathinfo($name, PATHINFO_EXTENSION)),
                ];
            }
            if ($isDir) {
                $this->walk($full, $rel, $needle, $results, $limit);
            }
        }
    }

    private function assertName(string $name): string
    {
        $name = trim($name);
        if (
            $name === '' || $name === '.' || $name === '..'
            || str_contains($name, '/') || str_contains($name, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $name)
        ) {
            throw new RuntimeException('名称不合法。');
        }
        if (mb_strlen($name, 'UTF-8') > 120) {
            throw new RuntimeException('名称不能超过 120 个字符。');
        }
        return $name;
    }

    private function joinRel(string $dir, string $name): string
    {
        return $dir === '' ? $name : $dir . '/' . $name;
    }

    public function createFolder(string $relativeDir, string $name): string
    {
        $relativeDir = $this->normalize($relativeDir);
        $name = $this->assertName($name);
        $dir = $this->resolve($relativeDir);
        if (!is_dir($dir)) {
            throw new RuntimeException('目标目录不存在。');
        }
        $target = $dir . '/' . $name;
        if (file_exists($target) || is_link($target)) {
            throw new RuntimeException('已存在同名项目。');
        }
        if (!mkdir($target, 0755)) {
            throw new RuntimeException('创建文件夹失败。');
        }
        return $this->joinRel($relativeDir, $name);
    }

    public function createFile(string $relativeDir, string $name): string
    {
        $relativeDir = $this->normalize($relativeDir);
        $name = $this->assertName($name);
        $dir = $this->resolve($relativeDir);
        if (!is_dir($dir)) {
            throw new RuntimeException('目标目录不存在。');
        }
        $target = $dir . '/' . $name;
        if (file_exists($target) || is_link($target)) {
            throw new RuntimeException('已存在同名项目。');
        }
        $handle = @fopen($target, 'x');
        if ($handle === false) {
            throw new RuntimeException('创建文件失败。');
        }
        fclose($handle);
        @chmod($target, 0644);
        return $this->joinRel($relativeDir, $name);
    }

    public function upload(string $relativeDir, array $file): string
    {
        $relativeDir = $this->normalize($relativeDir);
        $dir = $this->resolve($relativeDir);
        if (!is_dir($dir)) {
            throw new RuntimeException('目标目录不存在。');
        }
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException($this->uploadError($error));
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('上传失败。');
        }
        $name = basename(str_replace('\\', '/', (string)($file['name'] ?? '')));
        if ($name === '') {
            $name = '未命名文件';
        }
        $name = $this->assertName($name);
        $path = $this->uniquePath($dir, $name);
        if (!move_uploaded_file($tmp, $path)) {
            throw new RuntimeException('保存文件失败。');
        }
        @chmod($path, 0644);
        return basename($path);
    }

    private function uniquePath(string $dir, string $name): string
    {
        $candidate = $dir . '/' . $name;
        if (!file_exists($candidate) && !is_link($candidate)) {
            return $candidate;
        }
        $info = pathinfo($name);
        $stem = $info['filename'];
        $ext = isset($info['extension']) && $info['extension'] !== '' ? '.' . $info['extension'] : '';
        for ($i = 1; $i < 10000; $i++) {
            $candidate = $dir . '/' . $stem . ' (' . $i . ')' . $ext;
            if (!file_exists($candidate) && !is_link($candidate)) {
                return $candidate;
            }
        }
        throw new RuntimeException('无法生成唯一文件名。');
    }

    private function uploadError(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '文件超过服务器允许的大小。',
            UPLOAD_ERR_PARTIAL => '文件只上传了一部分，请重试。',
            UPLOAD_ERR_NO_FILE => '没有选择文件。',
            UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录。',
            UPLOAD_ERR_CANT_WRITE => '写入磁盘失败。',
            UPLOAD_ERR_EXTENSION => '上传被扩展中止。',
            default => '上传失败。',
        };
    }

    public function readText(string $relative, int $maxBytes): string
    {
        $path = $this->resolve($relative);
        if (!is_file($path)) {
            throw new RuntimeException('文件不存在。');
        }
        $size = (int)filesize($path);
        if ($size > $maxBytes) {
            throw new RuntimeException('文件过大，无法在线编辑（上限 ' . format_size($maxBytes) . '）。');
        }
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('无法读取文件。');
        }
        if (str_contains(substr($content, 0, 8192), "\0")) {
            throw new RuntimeException('该文件不是文本文件，无法在线编辑。');
        }
        return $content;
    }

    public function saveText(string $relative, string $content, int $maxBytes): void
    {
        $path = $this->resolve($relative);
        if (!is_file($path)) {
            throw new RuntimeException('文件不存在。');
        }
        if (strlen($content) > $maxBytes) {
            throw new RuntimeException('内容过大，无法保存（上限 ' . format_size($maxBytes) . '）。');
        }
        $head = @file_get_contents($path, false, null, 0, 8192);
        if (is_string($head) && str_contains($head, "\0")) {
            throw new RuntimeException('该文件不是文本文件，无法保存。');
        }
        if (@file_put_contents($path, $content, LOCK_EX) === false) {
            throw new RuntimeException('保存失败，请检查文件权限。');
        }
    }

    public function rename(string $relative, string $newName): string
    {
        $relative = $this->normalize($relative);
        if ($relative === '') {
            throw new RuntimeException('不能重命名根目录。');
        }
        $newName = $this->assertName($newName);
        $source = $this->resolve($relative);
        $parent = parent_rel($relative);
        $dir = dirname($source);
        $target = $dir . '/' . $newName;
        if ($target === $source) {
            return $relative;
        }
        if (file_exists($target) || is_link($target)) {
            throw new RuntimeException('已存在同名项目。');
        }
        if (!@rename($source, $target)) {
            throw new RuntimeException('重命名失败。');
        }
        return $this->joinRel($parent, $newName);
    }

    public function delete(string $relative): void
    {
        $relative = $this->normalize($relative);
        if ($relative === '') {
            throw new RuntimeException('不能删除根目录。');
        }
        $path = $this->resolve($relative);
        if (is_dir($path)) {
            $this->removeDir($path);
        } elseif (is_file($path)) {
            if (!@unlink($path)) {
                throw new RuntimeException('删除失败，请检查文件权限。');
            }
        } else {
            throw new RuntimeException('文件或目录不存在。');
        }
    }

    private function removeDir(string $dir): void
    {
        $entries = @scandir($dir);
        if ($entries === false) {
            throw new RuntimeException('无法读取目录。');
        }
        foreach ($entries as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $full = $dir . '/' . $name;
            if (is_link($full)) {
                @unlink($full);
            } elseif (is_dir($full)) {
                $this->removeDir($full);
            } elseif (!@unlink($full)) {
                throw new RuntimeException('删除失败：' . $name);
            }
        }
        if (!@rmdir($dir)) {
            throw new RuntimeException('删除目录失败。');
        }
    }
}
