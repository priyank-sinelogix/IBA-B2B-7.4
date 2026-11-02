<style>
    .mip-grid { display: flex; flex-wrap: wrap; gap: 10px; }
    .mip-thumb { position: relative; width: 84px; height: 84px; border-radius: 8px; overflow: hidden; border: 2px solid #dee2e6; }
    .mip-thumb.mip-main { border-color: #0fb98a; box-shadow: 0 0 0 2px rgba(15,185,138,.25); }
    .mip-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .mip-thumb .mip-remove {
        position: absolute; top: 2px; right: 2px; width: 20px; height: 20px; border-radius: 50%;
        background: rgba(0,0,0,.6); color: #fff; border: none; font-size: 12px; line-height: 1;
        display: flex; align-items: center; justify-content: center; cursor: pointer; padding: 0;
    }
    .mip-thumb .mip-star {
        position: absolute; top: 2px; left: 2px; width: 22px; height: 22px; border-radius: 50%;
        background: rgba(255,255,255,.92); border: none; font-size: 12px; line-height: 1; cursor: pointer;
        display: flex; align-items: center; justify-content: center; color: #adb5bd; padding: 0;
    }
    .mip-thumb.mip-main .mip-star { color: #f5a623; }
    .mip-thumb .mip-main-badge {
        position: absolute; bottom: 0; left: 0; right: 0; background: #0fb98a; color: #fff;
        font-size: 9px; text-align: center; padding: 1px 0; font-weight: 700; letter-spacing: .5px;
    }
    .mip-error { color: #dc3545; font-size: .8rem; margin-top: 4px; display: none; }
</style>

<script>
    /**
     * Reusable multi-image picker: images are added incrementally across
     * repeated native file-dialog opens (no need to re-pick everything
     * already chosen), previewed as thumbnails, individually removable,
     * and one can be starred as the main/cover image. On submit, the
     * starred image is moved to index 0 before being written into the
     * real file input — matching every backend's existing "first file =
     * cover" convention, so no server-side change is needed.
     */
    function initMultiImagePicker(opts) {
        var input = document.getElementById(opts.inputId);
        var addBtn = document.getElementById(opts.addBtnId);
        var preview = document.getElementById(opts.previewId);
        var errorEl = opts.errorId ? document.getElementById(opts.errorId) : null;
        if (!input || !preview) return;

        // mainFile tracks the actual File object chosen as the cover image
        // (not an index) so removing an earlier thumbnail can never cause
        // the "MAIN" badge to silently jump onto a different image.
        var files = [];
        var mainFile = null;

        function render() {
            preview.innerHTML = '';
            files.forEach(function (file, i) {
                var isMain = file === mainFile;
                var thumb = document.createElement('div');
                thumb.className = 'mip-thumb' + (isMain ? ' mip-main' : '');
                thumb.title = file.name;
                thumb.setAttribute('data-filename', file.name);

                var img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                thumb.appendChild(img);

                var star = document.createElement('button');
                star.type = 'button';
                star.className = 'mip-star';
                star.title = 'Set as main image';
                star.innerHTML = '<i class="fa' + (isMain ? 's' : 'r') + ' fa-star"></i>';
                star.onclick = function () { mainFile = file; render(); };
                thumb.appendChild(star);

                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'mip-remove';
                remove.innerHTML = '&times;';
                remove.title = 'Remove';
                remove.onclick = function () {
                    files.splice(i, 1);
                    if (mainFile === file) {
                        mainFile = files.length ? files[0] : null;
                    }
                    render();
                };
                thumb.appendChild(remove);

                if (isMain) {
                    var badge = document.createElement('div');
                    badge.className = 'mip-main-badge';
                    badge.textContent = 'MAIN';
                    thumb.appendChild(badge);
                }

                preview.appendChild(thumb);
            });
        }

        input.addEventListener('change', function () {
            Array.prototype.forEach.call(input.files, function (f) { files.push(f); });
            if (!mainFile && files.length) mainFile = files[0];
            input.value = '';
            if (errorEl) errorEl.style.display = 'none';
            render();
        });

        if (addBtn) {
            addBtn.addEventListener('click', function () { input.click(); });
        }

        var form = input.closest('form');
        if (form) {
            form.addEventListener('submit', function (e) {
                if (opts.required && files.length === 0) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (errorEl) { errorEl.textContent = 'Please add at least one image.'; errorEl.style.display = 'block'; }
                    preview.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return;
                }
                var ordered = mainFile ? [mainFile].concat(files.filter(function (f) { return f !== mainFile; })) : files.slice();
                var dt = new DataTransfer();
                ordered.forEach(function (f) { dt.items.add(f); });
                input.files = dt.files;
            });
        }
    }

    /**
     * Deletes one already-saved image from a version. Deliberately NOT a
     * nested <form> — these thumbnails sit inside the page's main edit
     * <form>, and HTML silently breaks nested forms (the browser drops the
     * inner <form> tag but keeps its fields, which can hijack the outer
     * form's method/action). A plain fetch() sidesteps that entirely.
     */
    function deleteVersionImage(btn, url) {
        if (!confirm('Remove this image from the version?')) return;
        var tokenInput = document.querySelector('input[name="_token"]');
        var body = new FormData();
        body.append('_token', tokenInput ? tokenInput.value : '');
        body.append('_method', 'DELETE');
        btn.disabled = true;
        fetch(url, { method: 'POST', body: body, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                if (r.ok) { window.location.reload(); }
                else { alert('Could not remove image.'); btn.disabled = false; }
            })
            .catch(function () { alert('Could not remove image.'); btn.disabled = false; });
    }
</script>
