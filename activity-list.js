const monthField = document.querySelector('#month');
if (monthField) {
    monthField.addEventListener('change', () => {
        if (monthField.validity.valid) monthField.form.requestSubmit();
    });
}
const searchField = document.querySelector('#log-search');
const logRows = [...document.querySelectorAll('.log-list tbody tr')];
if (searchField && logRows.length) {
    const footer = document.querySelector('.log-footer');
    const status = footer.querySelector('span');
    const pager = footer.querySelector('nav');
    const pageSize = 4;
    const terms = logRows.map(row => row.textContent.toLocaleLowerCase('id'));
    function renderList(page) {
        const term = searchField.value.trim().toLocaleLowerCase('id');
        let total = 0;
        const start = (page - 1) * pageSize;
        logRows.forEach((row,i) => {
            const match = terms[i].includes(term);
            row.hidden = !match || total < start || total >= start + pageSize;
            if (match) total++;
        });
        const pages = Math.max(1, Math.ceil(total/pageSize));
        status.textContent = total ? 'Menampilkan ' + (start+1) + '–' + Math.min(start+pageSize,total) + ' dari ' + total + ' kegiatan' : 'Tidak ada kegiatan yang cocok.';
        pager.replaceChildren();
        function button(label, target, title) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = label;
            btn.setAttribute('aria-label', title);
            if (target === page) btn.setAttribute('aria-current','page');
            btn.disabled = target < 1 || target > pages;
            btn.onclick = () => {
                renderList(target);
                pager.querySelector('[aria-current]').focus({preventScroll:true});
                document.querySelector('.dashboard-panel').scrollIntoView({block:'nearest'});
            };
            pager.append(btn);
        }
        button('‹', page-1, 'Sebelumnya');
        for (let n=Math.max(1,page-2); n<=Math.min(pages,page+2); n++) button(n,n,'Halaman '+n);
        button('›', page+1, 'Berikutnya');
    }
    renderList(1);
    searchField.addEventListener('input', () => renderList(1));
    document.addEventListener('click', event => {
        document.querySelectorAll('.log-menu[open]').forEach(menu => {
            if (!menu.contains(event.target)) menu.open = false;
        });
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') document.querySelectorAll('.log-menu[open]').forEach(menu => {
            menu.open = false;
            menu.querySelector('summary').focus();
        });
    });
} else if (searchField) searchField.disabled = true;
