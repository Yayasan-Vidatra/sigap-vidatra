/*
 * Kontak bantuan formulir dari Pengaturan (revisi 20-11), di Formulir Pengaduan dan halaman WBS. Hanya teks dan tautan
 * wa.me/mailto biasa: tanpa widget atau skrip pihak ketiga, sehingga aman untuk jalur /wbs.
 */
export default function KontakBantuan({ kontak }) {
    if (!kontak) {
        return null;
    }

    return (
        <section className="text-base">
            <h2 className="mb-1 text-lg font-bold">Kesulitan mengisi?</h2>
            <p className="text-redup">Hubungi {kontak.nama ?? 'petugas kami'}:</p>
            <ul className="text-redup">
                {kontak.tautanWa && (
                    <li>
                        WhatsApp{' '}
                        <a href={kontak.tautanWa} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center font-semibold text-tinta underline underline-offset-4">
                            {kontak.wa}
                        </a>
                    </li>
                )}
                {kontak.surel && (
                    <li>
                        Surel{' '}
                        <a href={`mailto:${kontak.surel}`} className="inline-flex min-h-11 items-center font-semibold break-all text-tinta underline underline-offset-4">
                            {kontak.surel}
                        </a>
                    </li>
                )}
            </ul>
            {kontak.jam && <p className="text-redup">Jam layanan: {kontak.jam}</p>}
        </section>
    );
}
