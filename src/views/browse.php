<?php
$all = array_merge($dirs, $files);
$total = count($all);
$searchParams = ['path' => $path];
if ($query !== '') {
    $searchParams['q'] = $query;
}
$sortUrl = function (string $column) use ($searchParams, $sort, $order): string {
    $nextOrder = ($sort === $column && $order === 'asc') ? 'desc' : 'asc';
    return url('browse', $searchParams + ['sort' => $column, 'order' => $nextOrder]);
};
$sortMark = function (string $column) use ($sort, $order): string {
    if ($sort !== $column) {
        return '';
    }
    return $order === 'asc' ? ' ↑' : ' ↓';
};
?>
<section class="panel">
    <div class="panel-top">
        <nav class="breadcrumb" aria-label="当前路径">
            <a href="<?= e(url('browse', $searchParams)) ?>">根目录</a>
            <?php foreach ($breadcrumbs as $crumb): ?>
                <span class="crumb-sep" aria-hidden="true">/</span>
                <a href="<?= e(url('browse', ['path' => $crumb['path']] + ($query !== '' ? ['q' => $query] : []))) ?>"><?= e($crumb['name']) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="toolbar">
            <form class="search-form" method="get" action="index.php">
                <input type="hidden" name="action" value="browse">
                <input type="hidden" name="path" value="<?= e($path) ?>">
                <input class="search-input" type="search" name="q" value="<?= e($query) ?>" placeholder="搜索当前目录及子目录" aria-label="搜索文件">
                <button class="btn btn-ghost" type="submit">搜索</button>
            </form>
            <button class="btn btn-primary" type="button" data-open-dialog="upload-dialog">上传文件</button>
            <button class="btn" type="button" data-open-dialog="mkdir-dialog">新建文件夹</button>
            <button class="btn" type="button" data-open-dialog="mkfile-dialog">新建文件</button>
        </div>
    </div>

    <?php if ($query !== ''): ?>
        <div class="search-summary">
            在 <strong><?= e($path === '' ? '根目录' : $path) ?></strong> 下搜索「<?= e($query) ?>」，找到 <?= $total ?> 项。
            <a href="<?= e(url('browse', ['path' => $path])) ?>">清除搜索</a>
        </div>
    <?php endif; ?>

    <form id="bulk-form" method="post" action="<?= e(url('delete')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($path) ?>">
    </form>

    <div class="file-list">
        <div class="list-head">
            <input type="checkbox" id="check-all" aria-label="全选">
            <a class="sort-link" href="<?= e($sortUrl('name')) ?>">名称<?= $sortMark('name') ?></a>
            <a class="sort-link" href="<?= e($sortUrl('size')) ?>">大小<?= $sortMark('size') ?></a>
            <a class="sort-link" href="<?= e($sortUrl('mtime')) ?>">修改时间<?= $sortMark('mtime') ?></a>
            <span class="actions-head">操作</span>
        </div>

        <?php if ($total === 0): ?>
            <div class="empty-state">
                <div class="empty-mark" aria-hidden="true"><i></i><i></i><i></i></div>
                <p><?= $query !== '' ? '没有匹配的文件或文件夹。' : '这里还是空的，上传文件或新建文件夹开始整理吧。' ?></p>
            </div>
        <?php endif; ?>

        <?php foreach ($all as $item): ?>
            <?php $isDir = $item['is_dir']; $itemPath = $item['path']; ?>
            <div class="file-row">
                <input type="checkbox" name="paths[]" value="<?= e($itemPath) ?>" form="bulk-form" class="row-check" aria-label="选择 <?= e($item['name']) ?>">
                <div class="file-name">
                    <span class="file-icon <?= $isDir ? 'icon-dir' : 'icon-file' ?>" aria-hidden="true">
                        <?php if ($isDir): ?>
                            <svg viewBox="0 0 24 24"><path d="M3 6.5A2.5 2.5 0 0 1 5.5 4h4l2 2h7A2.5 2.5 0 0 1 21 8.5v8A2.5 2.5 0 0 1 18.5 19h-13A2.5 2.5 0 0 1 3 16.5z"/></svg>
                        <?php else: ?>
                            <span class="ext-badge"><?= e($item['ext'] === '' ? 'FILE' : strtoupper(mb_substr($item['ext'], 0, 4))) ?></span>
                        <?php endif; ?>
                    </span>
                    <?php if ($isDir): ?>
                        <a href="<?= e(url('browse', ['path' => $itemPath])) ?>" class="name-link"><?= e($item['name']) ?></a>
                    <?php elseif (is_editable($item['name'])): ?>
                        <a href="<?= e(url('edit', ['path' => $itemPath])) ?>" class="name-link"><?= e($item['name']) ?></a>
                    <?php elseif (is_image($item['name'])): ?>
                        <a href="<?= e(url('download', ['path' => $itemPath, 'inline' => 1])) ?>" target="_blank" rel="noopener" class="name-link"><?= e($item['name']) ?></a>
                    <?php else: ?>
                        <a href="<?= e(url('download', ['path' => $itemPath])) ?>" class="name-link"><?= e($item['name']) ?></a>
                    <?php endif; ?>
                    <?php if ($query !== ''): ?>
                        <span class="rel-path" title="<?= e($itemPath) ?>"><?= e($itemPath) ?></span>
                    <?php endif; ?>
                </div>
                <span class="file-size"><?= $isDir ? '—' : e(format_size($item['size'])) ?></span>
                <span class="file-time"><?= e(date('Y-m-d H:i', $item['mtime'])) ?></span>
                <div class="file-actions">
                    <?php if ($isDir): ?>
                        <a class="btn btn-sm btn-ghost" href="<?= e(url('browse', ['path' => $itemPath])) ?>">打开</a>
                    <?php else: ?>
                        <a class="btn btn-sm btn-ghost" href="<?= e(url('download', ['path' => $itemPath])) ?>">下载</a>
                        <?php if (is_editable($item['name'])): ?>
                            <a class="btn btn-sm btn-ghost" href="<?= e(url('edit', ['path' => $itemPath])) ?>">编辑</a>
                        <?php endif; ?>
                    <?php endif; ?>
                    <button class="btn btn-sm btn-ghost" type="button" data-rename-path="<?= e($itemPath) ?>" data-rename-name="<?= e($item['name']) ?>">重命名</button>
                    <form method="post" action="<?= e(url('delete')) ?>" class="inline-form" data-confirm="确定删除「<?= e($item['name']) ?>」吗？文件夹将连同其中所有内容一并删除。">
                        <?= csrf_field() ?>
                        <input type="hidden" name="path" value="<?= e($itemPath) ?>">
                        <input type="hidden" name="back" value="<?= e($path) ?>">
                        <button class="btn btn-sm btn-danger" type="submit">删除</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="panel-foot">
        <span><?= count($dirs) ?> 个文件夹 · <?= count($files) ?> 个文件</span>
        <span>当前目录：<?= e($path === '' ? '根目录' : $path) ?></span>
    </div>
</section>

<div class="bulk-bar" id="bulk-bar" hidden>
    <span id="bulk-count">已选 0 项</span>
    <button class="btn btn-danger btn-sm" type="submit" form="bulk-form">删除所选</button>
</div>

<dialog class="dialog" id="upload-dialog">
    <form method="post" action="<?= e(url('upload', ['path' => $path])) ?>" enctype="multipart/form-data" class="dialog-body">
        <?= csrf_field() ?>
        <h2>上传文件</h2>
        <p class="dialog-sub">上传到 <?= e($path === '' ? '根目录' : $path) ?>，单个文件不能超过 <?= e($uploadMax) ?></p>
        <label class="dropzone" id="dropzone">
            <input type="file" name="files[]" id="upload-input" multiple required>
            <span class="dropzone-title">点击选择文件，或将文件拖到此处</span>
            <span class="dropzone-hint" id="upload-hint">支持多选</span>
        </label>
        <div class="dialog-actions">
            <button type="button" class="btn btn-ghost" data-close-dialog>取消</button>
            <button type="submit" class="btn btn-primary">开始上传</button>
        </div>
    </form>
</dialog>

<dialog class="dialog" id="mkdir-dialog">
    <form method="post" action="<?= e(url('create_folder', ['path' => $path])) ?>" class="dialog-body">
        <?= csrf_field() ?>
        <h2>新建文件夹</h2>
        <label class="field">
            <span>文件夹名称</span>
            <input type="text" name="name" required maxlength="120" placeholder="例如：项目资料">
        </label>
        <div class="dialog-actions">
            <button type="button" class="btn btn-ghost" data-close-dialog>取消</button>
            <button type="submit" class="btn btn-primary">创建</button>
        </div>
    </form>
</dialog>

<dialog class="dialog" id="mkfile-dialog">
    <form method="post" action="<?= e(url('create_file', ['path' => $path])) ?>" class="dialog-body">
        <?= csrf_field() ?>
        <h2>新建文件</h2>
        <label class="field">
            <span>文件名称</span>
            <input type="text" name="name" required maxlength="120" placeholder="例如：notes.md">
        </label>
        <div class="dialog-actions">
            <button type="button" class="btn btn-ghost" data-close-dialog>取消</button>
            <button type="submit" class="btn btn-primary">创建并编辑</button>
        </div>
    </form>
</dialog>

<dialog class="dialog" id="rename-dialog">
    <form method="post" action="<?= e(url('rename')) ?>" class="dialog-body">
        <?= csrf_field() ?>
        <h2>重命名</h2>
        <input type="hidden" name="path" id="rename-path" value="">
        <input type="hidden" name="back" value="<?= e($path) ?>">
        <label class="field">
            <span>新名称</span>
            <input type="text" name="name" id="rename-name" required maxlength="120">
        </label>
        <div class="dialog-actions">
            <button type="button" class="btn btn-ghost" data-close-dialog>取消</button>
            <button type="submit" class="btn btn-primary">保存</button>
        </div>
    </form>
</dialog>
