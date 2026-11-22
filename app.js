const dialog = document.querySelector('#activity-form');

function closeDialog(event) {
    if (dialog.hasAttribute('data-reopen')) return;
    event.preventDefault();
    dialog.close();
}

document.querySelectorAll('[data-open]').forEach(button => {
    button.addEventListener('click', () => dialog.showModal());
});
document.querySelectorAll('[data-close]').forEach(link => {
    link.addEventListener('click', closeDialog);
});
document.querySelectorAll('[data-delete]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm('Hapus kegiatan ini beserta semua foto evidennya?')) {
            event.preventDefault();
        }
    });
});
dialog.addEventListener('cancel', event => {
    if (dialog.hasAttribute('data-reopen')) {
        event.preventDefault();
        window.location.assign(dialog.querySelector('[data-close]').href);
    }
});
if (dialog.hasAttribute('data-reopen')) dialog.showModal();

const activityForm = dialog.querySelector('[data-translate-form]');
const details = activityForm.elements.details;
const english = activityForm.elements.english;
const translationStatus = document.querySelector('#translation-status');
const saveButton = activityForm.querySelector('[type=submit]');
let translatedSource = english.value.trim() ? details.value.trim() : '';
let manuallyEdited = Boolean(english.value.trim());
let englishRevision = 0;
let translationJob;
let previewTimer;

async function requestTranslation(source, revision) {
    const body = new URLSearchParams({
        action: 'translate',
        token: activityForm.elements.token.value,
        details: source,
    });
    const response = await fetch(activityForm.getAttribute('action'), { method: 'POST', body });
    const result = await response.json();
    if (!response.ok || typeof result.translation !== 'string') {
        throw new Error(result.error || 'Penerjemah lokal belum tersedia.');
    }
    if (details.value.trim() === source && englishRevision === revision) {
        english.value = result.translation;
        translatedSource = source;
        manuallyEdited = false;
        translationStatus.textContent = 'Terjemahan siap. Periksa dan koreksi bila perlu.';
    }
}

function translateDetails(source) {
    if (translationJob?.source === source) return;
    const revision = englishRevision;
    const job = { source };
    translationJob = job;
    translationStatus.textContent = 'Menerjemahkan detail kegiatan…';
    job.done = requestTranslation(source, revision).catch(error => {
        if (translationJob === job && details.value.trim() === source && englishRevision === revision) {
            translationStatus.textContent = error.message + ' Anda juga bisa mengisi terjemahan secara manual.';
        }
    }).finally(() => {
        if (translationJob === job) {
            translationJob = null;
        }
    });
}

details.addEventListener('input', () => {
    clearTimeout(previewTimer);
    const source = details.value.trim();
    if (source === translatedSource) return;
    if (manuallyEdited) {
        translationStatus.textContent = 'Detail berubah. Sesuaikan terjemahan atau kosongkan kolom Inggris agar dibuat ulang saat disimpan.';
        return;
    }
    english.value = '';
    translatedSource = '';
    if (source) {
        translationStatus.textContent = 'Terjemahan dibuat otomatis setelah Anda selesai mengetik.';
        previewTimer = setTimeout(() => translateDetails(source), 600);
    }
});

english.addEventListener('input', () => {
    clearTimeout(previewTimer);
    englishRevision++;
    manuallyEdited = Boolean(english.value.trim());
    translationStatus.textContent = manuallyEdited ? 'Terjemahan diedit manual.' : 'Terjemahan dibuat saat kegiatan disimpan.';
});

activityForm.addEventListener('submit', async event => {
    clearTimeout(previewTimer);
    const source = details.value.trim();
    if (english.value.trim() || translationJob?.source !== source) return;
    event.preventDefault();
    saveButton.disabled = true;
    await translationJob.done;
    saveButton.disabled = false;
    if (dialog.open && details.value.trim() === source) activityForm.requestSubmit();
});
