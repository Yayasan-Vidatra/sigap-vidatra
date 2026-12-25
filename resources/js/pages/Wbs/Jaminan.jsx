import { Head, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import KontakBantuan from '../../components/KontakBantuan';
import KontakDarurat from '../../components/KontakDarurat';
import PenampilBerkas from '../../components/PenampilBerkas';
import PublicLayout, { Tombol, judulBagian, judulBesar, wadahWbs } from '../../layouts/PublicLayout';
import Formulir from './Formulir';
import Lacak, { FormulirMasuk } from './Lacak';

const jaminan = [
    ['Identitas Anda dirahasiakan', 'Hanya penelaah berwenang yang bisa membukanya, dan setiap pembukaan tercatat.'],
    ['Kunjungan Anda tidak dicatat', 'Tanpa alamat IP, tanpa cookie, tanpa analitik.'],
    ['Tindakan balasan dilarang', 'Mutasi, penurunan nilai kinerja, atau intimidasi karena laporan bisa dilaporkan di sini.'],
];

function Hero({ lanjut, membuka, galat }) {
    return (
        <section className="bg-wbs-700 text-white">
            <div className={`${wadahWbs} flex flex-wrap items-end gap-x-20 gap-y-11 pt-10 pb-14 lg:pt-[84px] lg:pb-24`}>
                <div className="flex min-w-0 flex-[1.35_1_500px] flex-col items-start gap-6 max-sm:basis-full">
                    <h1 className={judulBesar}>Anda melihat pelanggaran. Laporkan dengan aman.</h1>
                    <p className="max-w-[540px] text-xl text-pretty text-wbs-200">
                        Kanal ini untuk pegawai dan pihak internal yang mengetahui kecurangan, pungutan tidak sah, atau suap di lingkungan Yayasan.
                    </p>
                    <Tombol varian="putih" onClick={lanjut} disabled={membuka} className="min-h-[58px]! px-7! text-lg!">
                        {membuka ? 'Membuka formulir…' : 'Saya mengerti, mulai melapor'}
                    </Tombol>
                    {galat && (
                        <p role="alert" className="rounded-[10px] bg-darurat-50 px-4 py-3 text-base font-semibold text-darurat-900">
                            {galat}
                        </p>
                    )}
                </div>
                <ul className="min-w-0 flex-[1_1_340px] text-lg max-sm:basis-full">
                    {jaminan.map(([judul, isi]) => (
                        <li key={judul} className="border-t border-wbs-500 py-4 last:pb-0">
                            <strong className="block">{judul}</strong>
                            <span className="text-wbs-200">{isi}</span>
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}

/** Matriks penerima (Rancangan r1 Bagian 3.1) dari server, dalam bahasa pelapor. */
function SiapaYangMenelaah({ penelaahan }) {
    const [pilihan, setPilihan] = useState(penelaahan[0].value);
    const kini = penelaahan.find((item) => item.value === pilihan);

    return (
        <section aria-labelledby="siapa" className={`${wadahWbs} flex flex-col gap-8 py-14 lg:py-24`}>
            <div className="flex max-w-[720px] flex-col gap-3.5">
                <h2 id="siapa" className={judulBagian}>
                    Laporan tidak dibaca oleh orang yang dilaporkan
                </h2>
                <p className="text-[19px] text-redup">Pilih siapa yang ingin Anda laporkan untuk melihat siapa yang akan menelaahnya.</p>
            </div>
            <div className="grid overflow-hidden rounded-2xl border border-[#d3dae8] bg-white md:grid-cols-[1fr_1.15fr]">
                <div role="group" aria-label="Kedudukan orang yang dilaporkan" className="flex min-w-0 flex-col gap-1 p-3">
                    {penelaahan.map((item) => (
                        <button
                            key={item.value}
                            type="button"
                            onClick={() => setPilihan(item.value)}
                            aria-pressed={item.value === pilihan}
                            className={`min-h-[54px] cursor-pointer rounded-[10px] px-4.5 py-3 text-left text-lg leading-snug font-semibold focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-wbs-600 ${
                                item.value === pilihan ? 'bg-wbs-700 text-white' : 'hover:bg-wbs-50'
                            }`}
                        >
                            {item.label}
                        </button>
                    ))}
                </div>
                <dl aria-live="polite" className="flex min-w-0 flex-col justify-center gap-6 bg-wbs-100 p-6 sm:p-10">
                    <div>
                        <dt className="text-redup">Ditelaah oleh</dt>
                        <dd className="font-judul text-[26px] leading-[1.15] font-bold lg:text-[34px]">{kini.penelaah}</dd>
                    </div>
                    <div>
                        <dt className="text-redup">Hasilnya disampaikan kepada</dt>
                        <dd className="text-xl font-bold">{kini.hasil}</dd>
                    </div>
                    <div className="border-t border-wbs-300 pt-4.5">
                        <dt className="text-redup">Tidak bisa membuka laporan ini</dt>
                        <dd className="text-xl font-bold">{kini.tertutup}</dd>
                    </div>
                </dl>
            </div>
        </section>
    );
}

const bisaDilaporkan = [
    'Kecurangan atau penyalahgunaan dana dan aset, termasuk BOS',
    'Pungutan tidak sah atau di luar pembukuan',
    'Suap atau gratifikasi',
    'Benturan kepentingan dalam pengadaan',
    'Manipulasi data atau laporan',
    'Tindakan balasan terhadap pelapor',
];

function YangBisaDilaporkan(darurat) {
    return (
        <section aria-labelledby="apa" className="bg-white">
            <div className={`${wadahWbs} flex flex-wrap items-start gap-x-20 gap-y-12 py-14 lg:py-24`}>
                <div className="flex min-w-0 flex-[1.3_1_480px] flex-col gap-6 max-sm:basis-full">
                    <h2 id="apa" className={judulBagian}>
                        Yang bisa dilaporkan
                    </h2>
                    <ul className="border-t-2 border-tinta text-[19px] leading-normal font-semibold">
                        {bisaDilaporkan.map((butir) => (
                            <li key={butir} className="border-b border-[#d3dae8] py-3.5">
                                {butir}
                            </li>
                        ))}
                    </ul>
                </div>
                <div className="flex min-w-0 flex-[1_1_340px] flex-col gap-5.5 text-redup max-sm:basis-full">
                    <h2 className="font-judul text-[25px] leading-tight font-bold text-tinta">Diteruskan ke pihak lain</h2>
                    <p>Anda tetap bisa melaporkannya di sini. Kami yang meneruskan.</p>
                    <p>
                        <strong className="block text-lg text-tinta">Kekerasan di sekolah</strong>
                        Ke Kepala Sekolah terkait, atau langsung ke Pokja BSAN bila Kepala Sekolah terlibat.
                    </p>
                    <p>
                        <strong className="block text-lg text-tinta">Kode etik, kecurangan nilai, kepegawaian</strong>
                        Ke Komite Etik.
                    </p>
                    <div className="flex flex-col gap-2 rounded-xl bg-darurat-50 px-5 py-4.5 text-darurat-900">
                        <strong className="text-lg">Ada siswa dalam bahaya?</strong>
                        <KontakDarurat {...darurat} />
                    </div>
                </div>
            </div>
        </section>
    );
}

function SetelahDikirim({ tenggat }) {
    const tahap = [
        ['Hari itu juga', 'Anda mendapat kode lacak. Kode tampil sekali saja, jadi simpan bersama PIN yang Anda buat. Keduanya tidak dapat dipulihkan.'],
        [`${tenggat.telaah} hari kerja`, 'Penelaah memutuskan apakah laporan layak diinvestigasi, dan bisa bertanya lewat halaman Lacak.'],
        [`${tenggat.investigasi} hari kerja`, `Investigasi, dapat diperpanjang ${tenggat.perpanjangan} hari kerja. Status terbaru tampil di halaman Lacak.`],
    ];

    return (
        <section aria-labelledby="proses" className={`${wadahWbs} flex flex-col gap-9 py-14 lg:py-24`}>
            <h2 id="proses" className={judulBagian}>
                Setelah laporan dikirim
            </h2>
            <ol className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,240px),1fr))] gap-y-8">
                {tahap.map(([judul, isi]) => (
                    <li key={judul} className="border-t-4 border-wbs-600 pt-4.5 pr-7">
                        <h3 className="font-judul text-[25px] leading-tight font-bold">{judul}</h3>
                        <p className="mt-2 text-redup">{isi}</p>
                    </li>
                ))}
            </ol>
        </section>
    );
}

function SaluranLain({ saluran, berkasJaminan, kontakBantuan }) {
    const daftar = [
        ['Surel', saluran.surel],
        ['Telepon/WhatsApp', saluran.telepon],
        ['Surat tertutup', saluran.surat],
    ].filter(([, isi]) => isi);

    return (
        <section aria-labelledby="lain" className={`${wadahWbs} flex flex-col gap-10 py-14 lg:py-24`}>
            <div className="flex flex-wrap items-start gap-x-20 gap-y-9">
                <div className="flex min-w-0 flex-[1_1_340px] flex-col gap-3 max-sm:basis-full">
                    <h2 id="lain" className="font-judul text-[28px] leading-[1.12] font-bold text-balance lg:text-[36px]">
                        Lebih nyaman lewat cara lain?
                    </h2>
                    <p className="text-redup">Sampaikan langsung kepada SPI. Tim WBS mencatatnya dengan aturan kerahasiaan yang sama.</p>
                </div>
                <div className="min-w-0 flex-[1.4_1_480px] max-sm:basis-full">
                    {daftar.length > 0 ? (
                        <dl className="border-t-2 border-tinta text-lg">
                            {daftar.map(([label, isi]) => (
                                <div key={label} className="flex flex-wrap gap-x-6 border-b border-[#cbd3e3] py-3.5">
                                    <dt className="flex-[0_0_170px] text-redup">{label}</dt>
                                    <dd className="min-w-0 flex-[1_1_220px] font-semibold break-words whitespace-pre-line">{isi}</dd>
                                </div>
                            ))}
                        </dl>
                    ) : (
                        <p className="border-t-2 border-tinta pt-4 text-redup">Alamat surel, nomor telepon/WhatsApp SPI, dan alamat surat sedang disiapkan.</p>
                    )}
                </div>
            </div>
            {berkasJaminan && (
                <details className="rounded-2xl border border-[#d3dae8] bg-white px-5 py-3 sm:px-7">
                    <summary className="min-h-11 cursor-pointer py-2.5 text-lg font-bold text-wbs-600">Baca dokumen jaminan kerahasiaan (PDF)</summary>
                    <div className="py-3">
                        <PenampilBerkas src={berkasJaminan} judul="Dokumen jaminan kerahasiaan WBS" />
                    </div>
                </details>
            )}
            <KontakBantuan kontak={kontakBantuan} />
        </section>
    );
}

/*
 * H-03 Jaminan Kerahasiaan WBS (US-06, F-01, F-03), halaman utama /wbs (redesign 25-12). Jaminan tampil di bagian
 * pertama, dan "Saya mengerti, mulai melapor" mengambil data Formulir WBS (H-04) lalu menampilkannya di halaman yang
 * sama; formulir tidak punya alamat sendiri, sehingga memuat ulang halaman kembali ke sini. Isian Lacak juga membuka
 * detail laporan di halaman yang sama. Dokumen jaminan kerahasiaan dibaca dari Pengaturan (H-19). Seluruh jalur /wbs
 * tidak memakai sesi, cookie, analitik, atau aset pihak ketiga.
 */
export default function Jaminan({ berkasJaminan, saluran, penelaahan, tenggat, kontakDarurat, jumlahUnitSekolah, kontakDaruratCadangan, kontakBantuan = null }) {
    const buka = useHttp({});
    const [galat, setGalat] = useState(null);
    const [formulir, setFormulir] = useState(null);
    const [laporan, setLaporan] = useState(null);

    async function lanjut() {
        setGalat(null);

        try {
            const hasil = await buka.post('/wbs/lapor/buka', {
                onHttpException: (jawaban) => {
                    setGalat(
                        jawaban.status === 429
                            ? 'Terlalu banyak permintaan dalam waktu singkat. Silakan coba lagi dalam satu menit.'
                            : 'Formulir belum terbuka karena gangguan. Silakan coba lagi.',
                    );
                },
                onNetworkError: () => setGalat('Koneksi terputus. Silakan coba lagi.'),
            });

            if (hasil) {
                setFormulir(hasil);
                window.scrollTo(0, 0);
            }
        } catch {
            // Galat sudah ditampilkan.
        }
    }

    if (formulir) {
        return (
            <Formulir
                {...formulir}
                onKeluar={() => {
                    setFormulir(null);
                    window.scrollTo(0, 0);
                }}
            />
        );
    }

    if (laporan) {
        return <Lacak laporanAwal={laporan} />;
    }

    return (
        <PublicLayout polos wbs>
            <Head title="Pelaporan Pelanggaran" />
            <Hero lanjut={lanjut} membuka={buka.processing} galat={galat} />
            <SiapaYangMenelaah penelaahan={penelaahan} />
            <YangBisaDilaporkan kontakDarurat={kontakDarurat} jumlahUnit={jumlahUnitSekolah} kontakDaruratCadangan={kontakDaruratCadangan} />
            <SetelahDikirim tenggat={tenggat} />
            <section id="lacak" aria-labelledby="lacak-judul" className="bg-wbs-100">
                <div className={`${wadahWbs} flex flex-wrap items-start gap-x-20 gap-y-7 py-12 lg:py-[72px]`}>
                    <div className="flex min-w-0 flex-[1_1_340px] flex-col gap-2.5 max-sm:basis-full">
                        <h2 id="lacak-judul" className="font-judul text-[28px] leading-[1.12] font-bold lg:text-[36px]">
                            Sudah pernah melapor?
                        </h2>
                        <p className="text-redup">Lihat status dan balas pesan penelaah dengan kode lacak dan PIN.</p>
                    </div>
                    <FormulirMasuk
                        sebaris
                        className="min-w-0 flex-[1.4_1_480px] max-sm:basis-full"
                        onMasuk={(data) => {
                            setLaporan(data);
                            window.scrollTo(0, 0);
                        }}
                    />
                </div>
            </section>
            <SaluranLain saluran={saluran} berkasJaminan={berkasJaminan} kontakBantuan={kontakBantuan} />
            <footer className="bg-wbs-700 text-white">
                <div className={`${wadahWbs} flex flex-wrap items-center justify-between gap-x-10 gap-y-6 py-10 lg:py-16`}>
                    <p className="max-w-[560px] flex-[1_1_340px] font-judul text-2xl leading-tight font-bold text-balance lg:text-[32px]">
                        Siapkan waktu sekitar 10 menit. Isian tidak disimpan di perangkat ini.
                    </p>
                    <Tombol varian="putih" onClick={lanjut} disabled={buka.processing} className="min-h-[58px]! px-7! text-lg!">
                        Mulai melapor
                    </Tombol>
                </div>
            </footer>
        </PublicLayout>
    );
}
