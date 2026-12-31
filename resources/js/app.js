// Cegah pengiriman ganda: tombol yang ditekan dikunci begitu form dikirim.
document.addEventListener('submit', (event) => {
    const button = event.submitter;
    if (!button?.dataset.busy) return;
    button.disabled = true;
    button.textContent = button.dataset.busy;
});

// Kembali lewat tombol Back memulihkan halaman lama, jadi kuncinya harus dilepas.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) window.location.reload();
});

// Pilih semua baris yang tampil, dan tunjukkan jumlah yang terpilih.
const selectAll = document.querySelector('[data-select-all]');
if (selectAll) {
    const rows = [...document.querySelectorAll('input[name="ids[]"]')];
    const count = document.querySelector('[data-selected-count]');
    const refresh = () => {
        const selected = rows.filter((row) => row.checked).length;
        count.textContent = `${selected} dari ${rows.length} data di halaman ini dipilih`;
        selectAll.checked = selected === rows.length;
        selectAll.indeterminate = selected > 0 && selected < rows.length;
    };
    selectAll.addEventListener('change', () => {
        rows.forEach((row) => (row.checked = selectAll.checked));
        refresh();
    });
    rows.forEach((row) => row.addEventListener('change', refresh));
    refresh();
}

// Dashboard: produk dan sumber langsung berlaku begitu dipilih, sama seperti tahun.
const filters = document.querySelector('[data-autosubmit]');
filters?.addEventListener('input', ({ target }) => {
    const picked = target.matches('select') || [...(target.list?.options ?? [])].some((option) => option.value === target.value);
    if (picked) filters.requestSubmit();
});
