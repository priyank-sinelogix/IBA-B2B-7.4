<script>
    // Heart button on a card / detail page: adds or removes the item in My Selections without a page reload.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.dl-toggle') : null;
        if (!btn) { return; }
        e.preventDefault();
        e.stopPropagation();
        btn.disabled = true;

        fetch('{{ url('/design-library/selections/toggle') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ type: btn.dataset.type, id: btn.dataset.id })
        }).then(function (r) {
            if (!r.ok) { throw new Error('HTTP ' + r.status); }
            return r.json();
        }).then(function (d) {
            btn.classList.toggle('selected', d.selected);
            btn.setAttribute('title', d.selected ? 'In My Selections — click to remove' : 'Add to My Selections');
            var label = btn.querySelector('.dl-toggle-label');
            if (label) { label.textContent = d.selected ? 'In My Selections' : 'Add to My Selections'; }
            document.querySelectorAll('.dl-selection-count').forEach(function (el) { el.textContent = d.count; });
        }).catch(function () {
            alert('Could not update My Selections. Please try again.');
        }).then(function () {
            btn.disabled = false;
        });
    });
</script>
