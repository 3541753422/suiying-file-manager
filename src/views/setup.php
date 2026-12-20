<div class="auth-card">
    <div class="auth-brand">
        <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
        <h1>初始化碎影</h1>
        <p>首次使用，请创建管理员账号</p>
    </div>
    <?php if (!empty($error)): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('setup')) ?>" class="stack" autocomplete="off">
        <?= csrf_field() ?>
        <label class="field">
            <span>管理员用户名</span>
            <input type="text" name="username" value="<?= e($username ?? '') ?>" required autofocus maxlength="20" placeholder="2-20 个字符">
        </label>
        <label class="field">
            <span>密码</span>
            <input type="password" name="password" required minlength="8" placeholder="至少 8 位">
        </label>
        <label class="field">
            <span>确认密码</span>
            <input type="password" name="confirm" required minlength="8">
        </label>
        <button class="btn btn-primary btn-block" type="submit">完成初始化</button>
    </form>
    <p class="auth-foot">账号信息仅保存在服务器本地</p>
</div>
