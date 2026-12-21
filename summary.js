(() => {
    const clearDialog = document.querySelector('#clear-recap-dialog');
    document.querySelector('#open-clear-recap')?.addEventListener('click', () => {
        clearDialog.querySelector('form').reset();
        clearDialog.showModal();
    });
    document.querySelector('#cancel-clear-recap')?.addEventListener('click', () => clearDialog.close());
    clearDialog?.querySelector('form').addEventListener('submit', () => {
        const button = clearDialog.querySelector('[type="submit"]');
        button.disabled = true;
        button.textContent = 'Menghapus data…';
    });
    const form = document.querySelector('#summary-form');
    if (!form) return;
    let queue = Promise.resolve();
    function bindPair(group) {
        const [source, target] = group.querySelectorAll('input, textarea');
        const status = group.querySelector('small');
        let timer;
        let revision = 0;
        const schedule = () => {
            clearTimeout(timer);
            const current = ++revision;
            const text = source.value.trim();
            target.value = '';
            status.textContent = text ? 'Menunggu terjemahan…' : '';
            if (!text) return;
            timer = setTimeout(() => {
                // Only load one local translation model at a time.
                queue = queue.then(async () => {
                    if (!group.isConnected || current !== revision) return;
                    status.textContent = 'Menerjemahkan…';
                    try {
                        const body = new URLSearchParams({
                            action: 'translate', token: form.elements.token.value, details: text
                        });
                        const response = await fetch(form.getAttribute('action'), {method:'POST', body});
                        const result = await response.json();
                        if (current !== revision) return;
                        if (!response.ok || !result.translation || result.translation.length > target.maxLength) {
                            throw new Error();
                        }
                        target.value = result.translation;
                        status.textContent = 'Terjemahan siap diperiksa.';
                    } catch {
                        if (current === revision) status.textContent = 'Isi terjemahan manual atau coba lagi saat menyimpan.';
                    }
                });
            }, 750);
        };
        source.addEventListener('input', schedule);
        target.addEventListener('input', () => {
            clearTimeout(timer);
            revision++;
            status.textContent = target.value.trim() ? 'Terjemahan diedit manual.' : 'Terjemahan dibuat saat disimpan.';
        });
        if (source.value.trim() && !target.value.trim()) schedule();
    }
    const add = form.querySelector('[data-add]');
    const template = form.querySelector('fieldset').cloneNode(true);
    function renumber() {
        const sections = form.querySelectorAll('fieldset');
        sections.forEach((section, i) => {
            section.querySelector('legend').textContent = 'Bagian ' + (i+1);
        });
        add.disabled = sections.length >= 30;
    }
    function addSection() {
        const section = template.cloneNode(true);
        section.querySelectorAll('input, textarea').forEach(field => field.value = '');
        add.parentElement.before(section);
        section.querySelectorAll('[data-pair]').forEach(bindPair);
        renumber();
        section.querySelector('input').focus();
    }
    form.querySelectorAll('[data-pair]').forEach(bindPair);
    renumber();
    add.addEventListener('click', addSection);
    form.addEventListener('click', event => {
        if (!event.target.matches('[data-remove]')) return;
        const section = event.target.closest('fieldset');
        const filled = [...section.querySelectorAll('input, textarea')].some(field => field.value.trim());
        if (filled && !window.confirm('Hapus bagian ini dari formulir? Perubahan berlaku setelah disimpan.')) return;
        section.remove();
        if (!form.querySelector('fieldset')) addSection();
        renumber();
    });
    form.addEventListener('submit', () => {
        const button = form.querySelector('button[type=submit]');
        button.disabled = true;
        button.textContent = 'Menyimpan ringkasan…';
    });
})();
