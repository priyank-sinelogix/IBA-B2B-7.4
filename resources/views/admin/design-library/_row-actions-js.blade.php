{{-- Row buttons (hide/show, delete) post through a throw-away form, because the list table
     already sits inside the bulk-action form and forms cannot be nested. --}}
<script>
    function dlAction(url, method, confirmText) {
        if (confirmText && !confirm(confirmText)) { return; }
        var form = document.createElement('form');
        form.method = 'POST';
        form.action = url;
        var fields = { _token: '{{ csrf_token() }}' };
        if (method && method !== 'POST') { fields._method = method; }
        Object.keys(fields).forEach(function (name) {
            var input = document.createElement('input');
            input.type = 'hidden'; input.name = name; input.value = fields[name];
            form.appendChild(input);
        });
        document.body.appendChild(form);
        form.submit();
    }

    document.addEventListener('DOMContentLoaded', function () {
        var all = document.getElementById('dlCheckAll');
        var boxes = function () { return document.querySelectorAll('.dl-row-check'); };
        var counter = document.getElementById('dlSelectedCount');
        var refresh = function () {
            var n = 0;
            boxes().forEach(function (b) { if (b.checked) { n++; } });
            if (counter) { counter.textContent = n; }
        };
        if (all) {
            all.addEventListener('change', function () {
                boxes().forEach(function (b) { b.checked = all.checked; });
                refresh();
            });
        }
        boxes().forEach(function (b) { b.addEventListener('change', refresh); });

        // Client picker + "needs clients" hint for the bulk bar.
        var action = document.getElementById('dlBulkAction');
        var clients = document.getElementById('dlBulkClients');
        if (action && clients) {
            ibaAjaxSelect2('#dlBulkClients', 'companies', { placeholder: 'Choose client(s)...' });
            var wrap = document.getElementById('dlBulkClientsWrap');
            var needs = ['make_restricted', 'make_exclusive', 'assign', 'unassign'];
            var toggle = function () { wrap.style.display = needs.indexOf(action.value) > -1 ? '' : 'none'; };
            action.addEventListener('change', toggle);
            toggle();

            document.getElementById('dlBulkForm').addEventListener('submit', function (e) {
                if (action.value === 'delete' && !confirm('Delete the ticked items permanently? This also removes their images.')) {
                    e.preventDefault();
                }
            });
        }
    });
</script>
