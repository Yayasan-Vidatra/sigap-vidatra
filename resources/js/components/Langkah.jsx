import { useEffect, useRef, useState } from 'react';
import { Tombol } from '../layouts/PublicLayout';

/*
 * Formulir bertahap untuk Formulir Pengaduan (H-02) dan Formulir WBS (H-04). Semua langkah tetap terpasang di halaman
 * dan hanya disembunyikan (atribut hidden), sehingga isian, unggahan yang sedang berjalan, dan CAPTCHA tidak hilang
 * saat berpindah langkah.
 */

/** Kolom galat dari server bisa berupa "terlapor.0.nama"; dicocokkan dengan kolom induknya. */
function langkahKolom(kolomPerLangkah, kunci) {
    return kolomPerLangkah.findIndex((kolom) => kolom.some((nama) => kunci === nama || kunci.startsWith(`${nama}.`)));
}

/**
 * kolomPerLangkah: daftar nama kolom di setiap langkah, untuk membuka langkah pertama yang isiannya ditolak server.
 */
export function useLangkah(kolomPerLangkah) {
    const [langkah, setLangkah] = useState(0);
    const [terjauh, setTerjauh] = useState(0);
    const pertama = useRef(true);

    useEffect(() => {
        if (pertama.current) {
            pertama.current = false;

            return;
        }

        window.scrollTo(0, 0);
        document.getElementById(`judul-langkah-${langkah}`)?.focus({ preventScroll: true });
    }, [langkah]);

    function buka(nomor) {
        setLangkah(nomor);
        setTerjauh((sebelum) => Math.max(sebelum, nomor));
    }

    function bukaGalat(galat) {
        const nomor = Object.keys(galat)
            .map((kunci) => langkahKolom(kolomPerLangkah, kunci))
            .filter((indeks) => indeks >= 0);

        if (nomor.length > 0) {
            buka(Math.min(...nomor));
        }
    }

    return { langkah, terjauh, terakhir: langkah === kolomPerLangkah.length - 1, buka, bukaGalat };
}

/** Memindahkan fokus ke isian pertama yang ditolak di langkah yang sedang tampil. */
export function fokusGalatPertama() {
    window.setTimeout(() => {
        const elemen = Array.from(document.querySelectorAll('form [aria-invalid="true"]')).find((calon) => calon.offsetParent !== null);
        const sasaran = elemen?.matches('input, select, textarea') ? elemen : elemen?.querySelector('input');
        sasaran?.focus();
    }, 0);
}

const WARNA = {
    pengaduan: { isi: 'bg-pengaduan-700', kosong: 'bg-pengaduan-200' },
    wbs: { isi: 'bg-wbs-600', kosong: 'bg-[#bcc6da]' },
};

export function PenandaLangkah({ judul, nama, langkah, terjauh, onBuka, catatan, warna = 'pengaduan' }) {
    return (
        <div className="mb-6 flex flex-col gap-3.5 sm:mb-8">
            <div className="flex flex-wrap justify-between gap-x-5 gap-y-0.5 text-base text-redup">
                <span>
                    {judul}, langkah{' '}
                    <strong className="text-tinta">
                        {langkah + 1} dari {nama.length}
                    </strong>
                </span>
                {catatan && <span role="status">{catatan}</span>}
            </div>
            <ol aria-label="Langkah pengisian" className="grid gap-1.5" style={{ gridTemplateColumns: `repeat(${nama.length}, minmax(0, 1fr))` }}>
                {nama.map((label, i) => (
                    <li key={label}>
                        <button
                            type="button"
                            onClick={() => onBuka(i)}
                            disabled={i > terjauh}
                            aria-current={i === langkah ? 'step' : undefined}
                            aria-label={`Langkah ${i + 1}: ${label}`}
                            className={`block min-h-11 w-full text-left text-sm font-semibold enabled:cursor-pointer sm:text-[15px] ${i === langkah ? 'text-tinta' : 'text-redup'}`}
                        >
                            <span className={`mb-2 block h-2 rounded ${i <= langkah ? WARNA[warna].isi : WARNA[warna].kosong}`} />
                            {label}
                        </button>
                    </li>
                ))}
            </ol>
        </div>
    );
}

export function Langkah({ nomor, langkah, children }) {
    return (
        <div hidden={nomor !== langkah} className="flex flex-col gap-7">
            {children}
        </div>
    );
}

export function TombolLangkah({ langkah, onMundur, labelMaju, nonaktif = false, warna = 'pengaduan' }) {
    return (
        <div className="flex justify-between gap-3">
            {langkah > 0 && (
                <Tombol varian="garis" onClick={onMundur} className="shrink-0 px-4.5!">
                    Kembali
                </Tombol>
            )}
            <Tombol type="submit" varian={warna === 'wbs' ? 'wbs' : 'utama'} disabled={nonaktif} className="ml-auto min-h-14! max-w-72 flex-1 px-4!">
                {labelMaju}
            </Tombol>
        </div>
    );
}
