<div class="auth-card">
    <div class="auth-brand">
        <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
        <h1>碎影文件管理系统</h1>
        <p>登录后管理你的文件</p>
    </div>
    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('login')) ?>" class="stack" autocomplete="off">
        <?= csrf_field() ?>
        <label class="field">
            <span>用户名</span>
            <input type="text" name="username" value="<?= e($username ?? '') ?>" required autofocus maxlength="20">
        </label>
        <label class="field">
            <span>密码</span>
            <input type="password" name="password" required>
        </label>
        <button class="btn btn-primary btn-block" type="submit">登录</button>
    </form>
</div>
