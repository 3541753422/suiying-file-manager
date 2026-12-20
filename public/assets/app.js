(function () {
    'use strict';

    function openDialog(dialog) {
        if (!dialog) {
            return;
        }
        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) {
                dialog.showModal();
            }
        } else {
            dialog.setAttribute('open', '');
        }
        var input = dialog.querySelector('input:not([type="hidden"]):not([type="file"])');
        if (input) {
            input.focus();
        }
    }

    function closeDialog(dialog) {
        if (!dialog) {
            return;
        }
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }

    document.querySelectorAll('[data-open-dialog]').forEach(function (button) {
        button.addEventListener('click', function () {
            openDialog(document.getElementById(button.dataset.openDialog));
        });
    });

    document.querySelectorAll('[data-close-dialog]').forEach(function (button) {
        button.addEventListener('click', function () {
            closeDialog(button.closest('dialog'));
        });
    });

    document.querySelectorAll('dialog').forEach(function (dialog) {
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) {
                closeDialog(dialog);
            }
        });
    });

    document.querySelectorAll('[data-rename-path]').forEach(function (button) {
        button.addEventListener('click', function () {
            var dialog = document.getElementById('rename-dialog');
            var pathInput = document.getElementById('rename-path');
            var nameInput = document.getElementById('rename-name');
            if (!dialog || !pathInput || !nameInput) {
                return;
            }
            pathInput.value = button.dataset.renamePath;
            nameInput.value = button.dataset.renameName;
            openDialog(dialog);
            nameInput.focus();
            nameInput.select();
        });
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        var message = form.dataset ? form.dataset.confirm : '';
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });

    var checkAll = document.getElementById('check-all');
    var rowChecks = Array.prototype.slice.call(document.querySelectorAll('.row-check'));
    var bulkBar = document.getElementById('bulk-bar');
    var bulkCount = document.getElementById('bulk-count');
    var bulkForm = document.getElementById('bulk-form');

    function selectedCount() {
        return rowChecks.filter(function (checkbox) {
            return checkbox.checked;
        }).length;
    }

    function refreshSelection() {
        var count = selectedCount();
        if (bulkCount) {
            bulkCount.textContent = '已选 ' + count + ' 项';
        }
        if (bulkBar) {
            bulkBar.hidden = count === 0;
        }
        if (checkAll) {
            checkAll.checked = rowChecks.length > 0 && count === rowChecks.length;
            checkAll.indeterminate = count > 0 && count < rowChecks.length;
        }
    }

    if (checkAll) {
        checkAll.addEventListener('change', function () {
            rowChecks.forEach(function (checkbox) {
                checkbox.checked = checkAll.checked;
            });
            refreshSelection();
        });
    }

    rowChecks.forEach(function (checkbox) {
        checkbox.addEventListener('change', refreshSelection);
    });
    refreshSelection();

    if (bulkForm) {
        bulkForm.addEventListener('submit', function (event) {
            if (selectedCount() === 0) {
                event.preventDefault();
                return;
            }
            if (!window.confirm('确定删除所选项目吗？文件夹将连同其中所有内容一并删除。')) {
                event.preventDefault();
            }
        });
    }

    var uploadInput = document.getElementById('upload-input');
    var dropzone = document.getElementById('dropzone');
    var uploadHint = document.getElementById('upload-hint');

    function updateUploadHint() {
        if (!uploadInput || !uploadHint) {
            return;
        }
        var count = uploadInput.files ? uploadInput.files.length : 0;
        uploadHint.textContent = count > 0 ? '已选择 ' + count + ' 个文件' : '支持多选';
    }

    if (uploadInput) {
        uploadInput.addEventListener('change', updateUploadHint);
    }

    if (dropzone && uploadInput) {
        ['dragenter', 'dragover'].forEach(function (name) {
            dropzone.addEventListener(name, function (event) {
                event.preventDefault();
                dropzone.classList.add('dragging');
            });
        });
        ['dragleave', 'drop'].forEach(function (name) {
            dropzone.addEventListener(name, function (event) {
                event.preventDefault();
                dropzone.classList.remove('dragging');
            });
        });
        dropzone.addEventListener('drop', function (event) {
            var files = event.dataTransfer && event.dataTransfer.files;
            if (files && files.length) {
                uploadInput.files = files;
                updateUploadHint();
            }
        });
    }

    var toast = document.querySelector('.toast');
    if (toast) {
        window.setTimeout(function () {
            toast.classList.add('hide');
            window.setTimeout(function () {
                toast.remove();
            }, 400);
        }, 4000);
    }

    var editor = document.getElementById('editor');
    if (editor) {
        document.addEventListener('keydown', function (event) {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                var form = editor.closest('form');
                if (form) {
                    form.requestSubmit();
                }
            }
        });
    }
})();
