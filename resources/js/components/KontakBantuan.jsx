/*
 * Kontak bantuan formulir dari Pengaturan (revisi 20-11), di Formulir Pengaduan dan halaman WBS. Hanya teks dan tautan
 * wa.me/mailto biasa: tanpa widget atau skrip pihak ketiga, sehingga aman untuk jalur /wbs.
 */
export default function KontakBantuan({ kontak }) {
    if (!kontak) {
        return null;
    }

    return (
        <section className="flex flex-col gap-2 rounded-[18px] border border-garis bg-white p-5 text-sm leading-relaxed text-slate-700 sm:p-6">
            <h2 className="text-[17px] font-extrabold text-slate-900">Kesulitan mengisi formulir?</h2>
            <p>Hubungi {kontak.nama ?? 'petugas kami'}:</p>
            <ul className="flex flex-col gap-1">
                {kontak.tautanWa && (
                    <li>
                        WhatsApp:{' '}
                        <a href={kontak.tautanWa} target="_blank" rel="noopener noreferrer" className="font-semibold text-slate-900 underline">
                            {kontak.wa}
                        </a>
                    </li>
                )}
                {kontak.surel && (
                    <li>
                        Surel:{' '}
                        <a href={`mailto:${kontak.surel}`} className="font-semibold break-words text-slate-900 underline">
                            {kontak.surel}
                        </a>
                    </li>
                )}
            </ul>
            {kontak.jam && <p className="text-slate-600">Jam layanan: {kontak.jam}</p>}
        </section>
    );
}
