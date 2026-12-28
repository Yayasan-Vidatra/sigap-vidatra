import { useState } from 'react';
import { Tombol } from '../layouts/PublicLayout';

/** Kode lacak besar di Bukti Lapor (H-05), beserta tombol salin dan tombol unduh dari halaman pemakainya. */
export default function KartuKode({ kode, wbs = false, children }) {
    const [tersalin, setTersalin] = useState(false);

    async function salin() {
        try {
            await navigator.clipboard.writeText(kode);
            setTersalin(true);
        } catch {
            setTersalin(false);
        }
    }

    return (
        <div className="flex flex-col gap-4">
            <div className={`flex flex-col gap-1.5 rounded-xl p-5 text-white sm:p-6 ${wbs ? 'bg-wbs-700' : 'bg-pengaduan-700'}`}>
                <span className="text-base text-wbs-200">Kode lacak</span>
                <strong className="font-judul text-[24px] leading-[1.1] tracking-wide [overflow-wrap:anywhere] sm:text-[42px]">{kode}</strong>
            </div>
            <div className="flex flex-wrap gap-3">
                {children}
                <Tombol varian="garis" onClick={salin} className="min-h-14! flex-[1_1_160px]">
                    <span aria-live="polite">{tersalin ? 'Kode tersalin' : 'Salin kode'}</span>
                </Tombol>
            </div>
        </div>
    );
}
