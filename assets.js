const search = document.querySelector('.assets input[type=search]');
const rows = [...document.querySelectorAll('.assets tbody tr')];
const filters = document.querySelectorAll('[data-filter]');
const statusSelect = document.querySelector('#asset-status-filter');
const filteredExport = document.querySelector('[data-export-filtered]');
function refreshList() {
    const term = search.value.trim().toLowerCase();
    const status = statusSelect?.value || document.querySelector('[data-filter][aria-pressed=true]')?.dataset.filter;
    let count = 0;
    for (const row of rows) {
        const data = JSON.parse(row.dataset.item || '{}').data;
        const text = row.textContent + ' ' + (data?.serial || '');
        row.hidden = Boolean(status && status !== 'Semua' && row.dataset.status !== status) || !text.toLowerCase().includes(term);
        if (!row.hidden) count++;
    }
    document.querySelector('#count').textContent = count + ' data';
    document.querySelector('.assets .empty').hidden = count > 0;
    if (filteredExport) {
        const url = new URL(filteredExport.href, window.location.href);
        if (term) url.searchParams.set('q', term); else url.searchParams.delete('q');
        if (status && status !== 'Semua') url.searchParams.set('status', status); else url.searchParams.delete('status');
        filteredExport.href = url.toString();
    }
}
search.addEventListener('input', refreshList);
filters.forEach(btn => btn.addEventListener('click', () => {
    filters.forEach(other => other.setAttribute('aria-pressed', String(other === btn)));
    if (statusSelect) statusSelect.value = btn.dataset.filter;
    refreshList();
}));
statusSelect?.addEventListener('change', () => {
    filters.forEach(btn => btn.setAttribute('aria-pressed', String(btn.dataset.filter === statusSelect.value)));
    refreshList();
});
refreshList();

const importDialog = document.querySelector('#excel-import');
if (importDialog) {
    document.querySelector('#open-import').onclick = () => importDialog.showModal();
    importDialog.querySelectorAll('[data-cancel-import]').forEach(btn => btn.onclick = () => importDialog.close());
    importDialog.querySelector('form').addEventListener('submit', () => {
        const submit = importDialog.querySelector('[type=submit]');
        submit.disabled = true;
        submit.textContent = 'Mengimpor…';
    });
}
const dialog = document.querySelector('#asset-editor');
const detailDialog = document.querySelector('#asset-detail');
const detailGrid = document.querySelector('#asset-detail-grid');
const detailSubtitle = document.querySelector('#asset-detail-subtitle');
document.querySelectorAll('[popovertarget]').forEach(trigger => {
    const menu = document.getElementById(trigger.getAttribute('popovertarget'));
    menu.addEventListener('toggle', () => {
        if (!menu.matches(':popover-open')) return;
        const anchor = trigger.getBoundingClientRect();
        const left = Math.max(8, Math.min(anchor.right - menu.offsetWidth, window.innerWidth - menu.offsetWidth - 8));
        const top = anchor.bottom + menu.offsetHeight + 8 < window.innerHeight
            ? anchor.bottom + 6
            : Math.max(8, anchor.top - menu.offsetHeight - 6);
        menu.style.left = `${left}px`;
        menu.style.top = `${top}px`;
    });
});
document.querySelectorAll('[data-close-detail]').forEach(btn => btn.onclick = () => detailDialog.close());
document.querySelectorAll('[data-close]').forEach(btn => btn.onclick = () => dialog.close());
document.querySelectorAll('[data-task]').forEach(btn => btn.onclick = () => {
    const task = btn.dataset.task;
    const item = JSON.parse(btn.closest('tr')?.dataset.item || '{}');
    btn.closest('[popover]')?.hidePopover();
    if (task === 'detail') {
        const data = item.data || {};
        const labels = {
            name:'Nama perangkat', code:'Kode inventaris', serial:'Serial number', model:'Merek / model',
            condition:'Kondisi fisik', charger:'Charger', chargerId:'Serial number charger', bag:'Tas / kotak',
            state:'Status kesiapan', staff:'Pengguna saat ini', position:'Jabatan pengguna', location:'Lokasi',
            checked:'Tanggal pemeriksaan', notes:'Keterangan', service_status:'Status servis', service_date:'Tanggal servis',
            service_issue:'Kendala / tindakan servis', service_vendor:'Vendor / teknisi', service_staff:'Staff/PIC servis',
            service_evidence:'Eviden servis', loan_charger:'Charger dipinjam', loan_bag:'Tas dipinjam',
            loan_staff:'Staff/PIC peminjaman', loan_evidence:'Eviden peminjaman'
        };
        const detailRows = [
            ['Status perangkat', btn.closest('tr')?.dataset.status || 'Perlu dicek'],
            ['Nama pengguna saat ini', item.borrower || data.staff || '—']
        ];
        if (item.page === 'enterprise') detailRows.splice(1, 0, ['Nama pemilik aset', item.owner || '—']);
        for (const [key, value] of Object.entries(data)) {
            if (!labels[key] || value === '' || value == null || (key === 'staff' && item.page === 'laptops')) continue;
            detailRows.push([labels[key], String(value)]);
        }
        detailGrid.innerHTML = detailRows.map(([label, value]) => `<div class="asset-detail-item"><dt>${escapeHtml(label)}</dt><dd>${escapeHtml(value)}</dd></div>`).join('');
        detailSubtitle.textContent = [data.name, item.code || data.code || data.serial].filter(Boolean).join(' · ');
        detailDialog.showModal();
        return;
    }
    const form = dialog.querySelector('form');
    form.reset();
    const fields = form.elements;
    fields.action.value = task;
    fields.id.value = item.id || '';
    fields.version.value = item.version || '';
    for (const group of form.querySelectorAll('[data-mode]')) {
        group.hidden = group.disabled = group.dataset.mode !== task;
    }
    if (task === 'save') {
        const data = {...item.data, code: item.code ?? item.data?.code, owner: item.owner};
        for (const input of form.querySelectorAll('[data-mode="save"] [name]')) {
            input.value = data[input.name] ?? '';
        }
        const code = fields.namedItem('code');
        code.required = !fields.namedItem('category') && (!item.id || Boolean(data.code));
    }
    if (task === 'service') {
        fields.service_status.value = item.data?.service_status || 'Diajukan';
        fields.service_date.value = item.data?.service_date || new Date().toISOString().slice(0, 10);
        fields.service_issue.value = item.data?.service_issue || '';
        fields.service_vendor.value = item.data?.service_vendor || '';
    }
    const titles = {save:item.id?'Edit aset':'Tambah aset',lend:'Pinjam laptop',return:'Kembalikan laptop',swap:'Tukar laptop',service:'Catat servis laptop'};
    dialog.querySelector('h2').textContent = titles[task];
    dialog.querySelector('#summary').textContent = task === 'save'
        ? (fields.bag ? 'Untuk peminjaman, pilih kondisi Baik dan status Siap Digunakan. Kosongkan Pengguna Saat Ini jika laptop belum digunakan.' : '')
        : [item.data.name,item.code,item.borrower || item.data.staff].filter(Boolean).join(' · ');
    dialog.querySelector('[type=submit]').textContent = task === 'save' && item.id ? 'Simpan perubahan' : task === 'save' ? 'Simpan' : titles[task];
    dialog.showModal();
    dialog.scrollTop = 0;
});

function escapeHtml(value) {
    return value.replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
}
