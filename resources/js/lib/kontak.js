/** Nomor telepon yang bisa diketuk; teks lain (mis. nama petugas) tetap ditampilkan tanpa tautan. */
export function tautanTelepon(kontak) {
    const angka = kontak.replace(/[^\d+]/g, '');

    return /^\+?\d{6,15}$/.test(angka) ? `tel:${angka}` : null;
}

export function rentangHari({ min, maks }) {
    return min === maks ? `${min} hari kerja` : `${min}–${maks} hari kerja`;
}
