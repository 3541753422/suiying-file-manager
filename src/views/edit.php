<section class="editor-panel">
    <div class="editor-head">
        <div>
            <nav class="breadcrumb" aria-label="返回路径">
                <a href="<?= e(url('browse', ['path' => $backDir])) ?>">返回目录</a>
                <span class="crumb-sep" aria-hidden="true">/</span>
                <span><?= e($path) ?></span>
            </nav>
            <h1 class="editor-title"><?= e(basename($path)) ?></h1>
        </div>
        <div class="editor-meta"><?= e(format_size($size)) ?> · UTF-8 文本</div>
    </div>
    <form method="post" action="<?= e(url('save')) ?>" class="editor-form">
        <?= csrf_field() ?>
        <input type="hidden" name="path" value="<?= e($path) ?>">
        <textarea id="editor" name="content" spellcheck="false" wrap="off"><?= e($content) ?></textarea>
        <div class="editor-actions">
            <a class="btn btn-ghost" href="<?= e(url('browse', ['path' => $backDir])) ?>">返回目录</a>
            <button class="btn btn-primary" type="submit">保存 <kbd>Ctrl</kbd> + <kbd>S</kbd></button>
        </div>
    </form>
</section>
