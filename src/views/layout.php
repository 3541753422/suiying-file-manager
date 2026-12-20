<?php
$appName = (string)app_config('name');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? $appName) ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<div class="bg-shards" aria-hidden="true"><i></i><i></i><i></i></div>
<?php if (!empty($showNav)): ?>
<header class="topbar">
    <a class="brand" href="<?= e(url()) ?>">
        <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
        <span class="brand-text">碎影<small>文件管理系统</small></span>
    </a>
    <div class="topbar-right">
        <span class="user-chip"><?= e($currentUser ?? '') ?></span>
        <form method="post" action="<?= e(url('logout')) ?>" class="inline-form">
            <?= csrf_field() ?>
            <button class="btn btn-ghost" type="submit">退出登录</button>
        </form>
    </div>
</header>
<?php endif; ?>
<main class="container">
<?= $content ?>
</main>
<?php if (!empty($flash) && !empty($flash['message'])): ?>
<div class="toast toast-<?= e($flash['type'] ?? 'success') ?>" role="status"><?= e($flash['message']) ?></div>
<?php endif; ?>
<script src="assets/app.js"></script>
</body>
</html>
