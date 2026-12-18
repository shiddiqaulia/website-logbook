(() => {
    const form = document.querySelector('#manual-report-form');
    if (!form) return;
    const savingDialog = document.querySelector('#manual-report-saving');
    const saveButton = form.querySelector('button[type="submit"]');
    const clearButton = form.querySelector('#clear-manual-report');
    let saving = false;

    // Submit fires only after the browser validates the form.
    form.addEventListener('submit', event => {
        if (saving) {
            event.preventDefault();
            return;
        }
        saving = true;
        saveButton.disabled = true;
        savingDialog.showModal();
    });
    savingDialog.addEventListener('cancel', event => event.preventDefault());
    window.addEventListener('pageshow', () => {
        saving = false;
        saveButton.disabled = false;
        if (savingDialog.open) savingDialog.close();
    });

    clearButton.addEventListener('click', () => {
        if (!window.confirm('Kosongkan semua field pada formulir laporan? Data tersimpan tidak berubah sampai Anda menekan Simpan Laporan.')) return;
        form.querySelectorAll('input:not([type="hidden"]), textarea, select').forEach(field => {
            field.value = '';
        });
        const rows = team?.querySelectorAll('[data-member]') ?? [];
        rows.forEach((row, index) => {
            if (index > 0) row.remove();
        });
        team?.querySelectorAll('[data-member] input').forEach(input => {
            input.value = '';
            input.name = input.name.replace(/\[\d+\]/, '[0]');
        });
        form.querySelectorAll('[data-pair] small').forEach(status => status.textContent = '');
    });

    const addMember = form.querySelector('#add-member');
    const team = form.querySelector('#report-team');
    team.addEventListener('click', event => {
        if (!event.target.matches('.remove-member')) return;
        const rows = team.querySelectorAll('[data-member]');
        const row = event.target.closest('[data-member]');
        const filled = [...row.querySelectorAll('input')].some(input => input.value.trim());
        if (filled && !window.confirm('Hapus anggota ini dari laporan?')) return;
        if (rows.length === 1) {
            row.querySelectorAll('input').forEach(input => input.value = '');
            return;
        }
        row.remove();
        team.querySelectorAll('[data-member] input').forEach(input => {
            input.name = input.name.replace(/\[\d+\]/, '[' + [...team.querySelectorAll('[data-member]')].indexOf(input.closest('[data-member]')) + ']');
        });
    });
    addMember.addEventListener('click', () => {
        const rows = form.querySelectorAll('[data-member]');
        const row = rows[0].cloneNode(true);
        row.querySelectorAll('input').forEach(input => {
            input.name = input.name.replace(/\[\d+\]/, '[' + rows.length + ']');
            input.value = '';
        });
        addMember.before(row);
        row.querySelector('input').focus();
    });
    let queue = Promise.resolve();
    form.querySelectorAll('[data-pair]').forEach(group => {
        const [source, target] = group.querySelectorAll('textarea');
        const status = group.querySelector('small');
        let timer, revision = 0;
        source.addEventListener('input', () => {
            clearTimeout(timer);
            const current = ++revision;
            target.value = '';
            status.textContent = 'Menunggu terjemahan…';
            timer = setTimeout(() => {
                queue = queue.then(async () => {
                    if (current !== revision || !source.value.trim()) return;
                    status.textContent = 'Menerjemahkan…';
                    try {
                        const body = new URLSearchParams({action:'translate', token:form.elements.token.value, details:source.value.trim()});
                        const response = await fetch(form.action, {method:'POST', body});
                        const result = await response.json();
                        if (current !== revision) return;
                        if (!response.ok || !result.translation) throw new Error();
                        target.value = result.translation;
                        status.textContent = 'Terjemahan siap diperiksa.';
                    } catch { if (current === revision) status.textContent = 'Terjemahan dapat diisi manual atau dicoba saat menyimpan.'; }
                });
            }, 700);
        });
        target.addEventListener('input', () => { clearTimeout(timer); revision++; status.textContent = 'Terjemahan diedit manual.'; });
    });
})();
