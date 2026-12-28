import { Head, Link, router, useForm } from '@inertiajs/react';
import { NomorDarurat } from '../components/KontakDarurat';
import TeksBerparagraf from '../components/TeksBerparagraf';
import PublicLayout, { Panah, Tombol, judulBagian, judulBesar, wadah } from '../layouts/PublicLayout';
import { contohKategori } from '../lib/contohKategori';
import { rentangHari } from '../lib/kontak';

/** Isian kode lacak di Beranda. Kode dikirim lewat POST ke /lacak seperti halaman Lacak, tidak pernah lewat URL. */
function LacakCepat() {
    const { data, setData, post, processing, errors } = useForm({ kode: '' });

    function kirim(e) {
        e.preventDefault();
        post('/lacak', {
            preserveScroll: true,
            // Verifikasi "Saya bukan robot" setelah beberapa kali gagal hanya ada di halaman Lacak.
            onError: (galat) => galat.altcha && router.visit('/lacak'),
        });
    }

    return (
        <form onSubmit={kirim} noValidate className="mt-1.5 flex flex-col gap-2.5 border-t border-white/25 pt-6">
            <label htmlFor="kode" className="font-semibold">
                Sudah pernah mengadu? Masukkan kode lacak
            </label>
            <div className="flex gap-2.5">
                <input
                    id="kode"
                    type="text"
                    autoComplete="off"
                    autoCapitalize="characters"
                    spellCheck={false}
                    placeholder="PGD-2612-XXXXXX"
                    value={data.kode}
                    onChange={(e) => setData('kode', e.target.value)}
                    aria-invalid={errors.kode ? true : undefined}
                    aria-describedby={errors.kode ? 'kode-galat' : undefined}
                    className="min-h-[52px] min-w-0 flex-1 rounded-[10px] bg-white px-4 py-3 text-[17px] text-tinta uppercase placeholder:text-slate-500 focus:outline-3 focus:outline-offset-2 focus:outline-white"
                />
                <Tombol type="submit" varian="garisPutih" disabled={processing} className="shrink-0 px-6!">
                    {processing ? 'Memeriksa…' : 'Lacak'}
                </Tombol>
            </div>
            {errors.kode && (
                <p id="kode-galat" role="alert" className="rounded-[10px] bg-darurat-50 px-4 py-3 text-base font-semibold text-darurat-900">
                    {errors.kode}
                </p>
            )}
        </form>
    );
}

const FOTO = {
    src: '/img/foto-siswa-900.jpg',
    srcSet: '/img/foto-siswa-900.jpg 900w, /img/foto-siswa-1800.jpg 1800w',
    webp: '/img/foto-siswa-900.webp 900w, /img/foto-siswa-1800.webp 1800w',
};

/*
 * Panel kiri berupa kaca buram biru di atas foto. Foto hanya mengisi sisi kanan, jadi pantulannya (foto yang sama,
 * dibalik) dipasang di belakang kaca agar warnanya menyambung. Warna kaca cukup pekat sehingga teks putih tetap
 * terbaca di browser yang tidak mendukung backdrop-filter.
 */
function Hero({ unit, targetPengaduan }) {
    return (
        <section className="relative isolate overflow-hidden bg-pengaduan-900 text-white">
            <div className="relative lg:static lg:grid lg:grid-cols-[minmax(24px,1fr)_minmax(0,600px)_minmax(0,600px)_minmax(0,1fr)]">
                <picture aria-hidden="true">
                    <source type="image/webp" srcSet="/img/foto-siswa-900.webp" />
                    <img
                        src={FOTO.src}
                        alt=""
                        className="absolute inset-0 -z-20 size-full -scale-y-100 object-cover object-[24%_40%] lg:right-[54%] lg:left-auto lg:w-[54%] lg:-scale-x-100 lg:scale-y-100"
                    />
                </picture>
                <div aria-hidden="true" className="absolute inset-0 -z-10 border-white/25 bg-kaca/78 backdrop-blur-2xl backdrop-saturate-50 max-lg:border-b lg:right-1/2 lg:border-r" />
                <div className="flex flex-col gap-5 px-5 py-10 sm:px-6 lg:col-start-2 lg:px-0 lg:py-[72px] lg:pr-10">
                    <h1 className={judulBesar}>Ada yang perlu dibenahi di sekolah?</h1>
                    <p className="max-w-[520px] text-lg text-pretty text-white/90 lg:text-xl">
                        Ceritakan kepada kami.{' '}
                        {targetPengaduan ? `Pengaduan Anda diperiksa dalam ${rentangHari(targetPengaduan.tanggapan)}, dan` : 'Pengaduan Anda diperiksa petugas, dan'}{' '}
                        tindak lanjutnya bisa dipantau sampai selesai.
                    </p>
                    {unit.length > 0 ? (
                        <div className="mt-2 flex flex-col gap-3">
                            <h2 className="font-semibold">Pengaduan ini untuk unit mana?</h2>
                            <ul className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                {unit.map((item) => (
                                    <li key={item.id}>
                                        <Tombol
                                            href={`/pengaduan?unit=${item.id}`}
                                            varian="kaca"
                                            className="min-h-[60px]! w-full justify-between! px-4.5! text-left! text-lg!"
                                        >
                                            {item.nama}
                                            <Panah className="text-pengaduan-700" />
                                        </Tombol>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ) : (
                        <Tombol href="/pengaduan" varian="kaca" className="self-start">
                            Buat pengaduan
                            <Panah />
                        </Tombol>
                    )}
                    <LacakCepat />
                </div>
            </div>
            <picture className="relative -z-20 block h-[300px] sm:h-[420px] lg:absolute lg:inset-y-0 lg:right-0 lg:left-[46%] lg:h-auto">
                <source type="image/webp" srcSet={FOTO.webp} sizes="(min-width: 1024px) 54vw, 100vw" />
                <img
                    src={FOTO.src}
                    srcSet={FOTO.srcSet}
                    sizes="(min-width: 1024px) 54vw, 100vw"
                    alt="Siswa SD YPVDP berpakaian adat dalam kegiatan sekolah"
                    width={1800}
                    height={1200}
                    fetchPriority="high"
                    className="absolute inset-0 size-full object-cover object-[24%_40%]"
                />
            </picture>
        </section>
    );
}

/*
 * Kontak darurat per unit dari Pengaturan. Unit yang kontaknya belum diisi mendapat kalimat cadangan dari server
 * (Unit::KONTAK_DARURAT_CADANGAN), sehingga halaman tidak mengajak menghubungi nomor yang tidak tampil.
 */
function Darurat({ kontakDarurat, unitTanpaKontakDarurat, kontakDaruratCadangan }) {
    const adaKontak = kontakDarurat.length > 0;

    return (
        <section aria-labelledby="darurat" className="bg-darurat-50 text-darurat-900">
            <div className={`${wadah} flex flex-wrap items-center gap-x-10 gap-y-3.5 py-6`}>
                <div className="min-w-0 flex-[1_1_380px]">
                    <h2 id="darurat" className="font-judul text-[22px] leading-tight font-bold text-balance">
                        Ada kekerasan atau bahaya? Jangan menunggu.
                    </h2>
                    <p className="mt-1 text-base">
                        {adaKontak ? 'Telepon kontak darurat unit.' : kontakDaruratCadangan} Laporan kekerasan diteruskan ke Kepala Sekolah paling
                        lambat 1&nbsp;×&nbsp;24&nbsp;jam.
                    </p>
                </div>
                {adaKontak && (
                    <ul className="grid min-w-0 flex-[1_1_520px] grid-cols-[repeat(auto-fit,minmax(130px,1fr))] gap-x-6 gap-y-2.5">
                        {kontakDarurat.map((item) => (
                            <li key={item.unit}>
                                <span className="block text-[15px]">{item.unit}</span>
                                <NomorDarurat kontak={item.kontak} className="text-darurat-700" />
                            </li>
                        ))}
                        {unitTanpaKontakDarurat.length > 0 && (
                            <li className="text-[15px]">
                                <span className="block">{unitTanpaKontakDarurat.join(', ')}</span>
                                <strong className="block pt-1.5">{kontakDaruratCadangan}</strong>
                            </li>
                        )}
                    </ul>
                )}
            </div>
        </section>
    );
}

function YangBisaDiadukan({ kategori, targetPengaduan }) {
    return (
        <section aria-labelledby="hal" className={`${wadah} flex flex-wrap items-start gap-x-[72px] gap-y-8 pt-14 pb-12 lg:pt-[100px] lg:pb-[72px]`}>
            <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-4 text-redup">
                <h2 id="hal" className={`${judulBagian} text-tinta`}>
                    Yang bisa Anda adukan
                </h2>
                <p>Untuk orang tua, siswa, alumni, dan masyarakat. Siswa memakai kontak orang tua atau wali.</p>
                {targetPengaduan && (
                    <p>
                        Semua pengaduan diselesaikan paling lama{' '}
                        <strong className="whitespace-nowrap text-tinta">{targetPengaduan.selesai.maks} hari kerja</strong>.
                    </p>
                )}
            </div>
            <ul className="min-w-0 flex-[2_1_560px] border-t-2 border-tinta max-sm:basis-full">
                {kategori.map((item) => (
                    <li key={item.id} className="border-b border-garis">
                        <Link href={`/pengaduan?kategori=${item.id}`} className="group flex items-center gap-5 py-4.5 focus-visible:outline-3 focus-visible:outline-pengaduan-700">
                            <span className="grid min-w-0 flex-1 items-baseline gap-x-6 gap-y-0.5 sm:grid-cols-[1fr_1.2fr]">
                                <span className="text-xl font-bold group-hover:text-pengaduan-700">{item.nama}</span>
                                <span className="text-base text-redup">{contohKategori(item.nama)}</span>
                            </span>
                            <Panah ukuran={22} className="text-pengaduan-700 transition-transform group-hover:translate-x-1 motion-reduce:transition-none" />
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}

const langkah = [
    ['Isi formulir', 'Sekitar 5 menit dari HP. Isian tersimpan otomatis bila terputus.'],
    ['Simpan kode lacak', 'Kode tampil setelah terkirim, juga ada di Bukti Lapor PDF.'],
    ['Petugas menindaklanjuti', 'Admin memeriksa, lalu unit sekolah terkait menangani.'],
    ['Anda yang menyatakan selesai', 'Terima atau tolak hasilnya, lalu beri penilaian.'],
];

function TandaSelesai() {
    return (
        <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" className="shrink-0 text-pengaduan-700">
            <circle cx="12" cy="12" r="12" fill="currentColor" />
            <path d="M7 12.5l3.2 3.2L17 9" fill="none" stroke="#fff" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

/** Gambaran halaman Lacak dengan isi contoh, bukan data laporan. */
function ContohLacak() {
    return (
        <figure className="flex min-w-0 flex-[1_1_420px] flex-col gap-3 max-sm:basis-full">
            <div className="overflow-hidden rounded-[14px] bg-white shadow-[0_18px_50px_rgba(20,32,61,0.14)]">
                <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-[#e1e7f2] px-6 py-5">
                    <strong className="font-judul text-xl">Toilet lantai 2 kotor</strong>
                    <span className="text-[15px] text-redup">SMP YPVDP</span>
                </div>
                <ol className="flex flex-col gap-4.5 px-6 pt-6 pb-6">
                    <li className="flex gap-3.5">
                        <TandaSelesai />
                        <strong className="flex-1">Diterima</strong>
                        <span className="text-[15px] text-redup">Senin, 08.55</span>
                    </li>
                    <li className="flex gap-3.5">
                        <TandaSelesai />
                        <strong className="flex-1">Diperiksa admin</strong>
                        <span className="text-[15px] text-redup">Senin, 12.47</span>
                    </li>
                    <li className="flex gap-3.5">
                        <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" className="shrink-0">
                            <circle cx="12" cy="12" r="10" fill="#F2CF7A" stroke="#14203D" strokeWidth="2" />
                        </svg>
                        <strong className="flex-1">Ditangani unit sekolah</strong>
                        <span className="text-[15px] text-redup">Sedang berjalan</span>
                    </li>
                    <li className="flex gap-3.5 text-redup">
                        <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" className="shrink-0">
                            <circle cx="12" cy="12" r="11" fill="none" stroke="#B4BED3" strokeWidth="2" />
                        </svg>
                        <span className="flex-1">Menunggu konfirmasi Anda</span>
                    </li>
                </ol>
                <div className="flex flex-col gap-2.5 bg-latar px-6 pt-5 pb-6 text-base leading-normal">
                    <div className="max-w-[84%] self-start rounded-[14px] rounded-tl border border-[#e1e7f2] bg-white px-3.5 py-2.5">
                        <span className="block text-sm text-redup">Petugas</span>
                        Terima kasih. Jadwal pembersihan sudah ditambah menjadi tiga kali sehari.
                    </div>
                    <div className="max-w-[84%] self-end rounded-[14px] rounded-tr bg-pengaduan-700 px-3.5 py-2.5 text-white">Sabunnya juga sering habis.</div>
                </div>
            </div>
            <figcaption className="text-[15px] text-redup">Contoh tampilan halaman Lacak.</figcaption>
        </figure>
    );
}

function CaraKerja() {
    return (
        <section id="cara" aria-labelledby="cara-judul" className="bg-pengaduan-50">
            <div className={`${wadah} flex flex-wrap items-center gap-x-[72px] gap-y-12 py-14 lg:py-[100px]`}>
                <div className="flex min-w-0 flex-[1_1_420px] flex-col gap-8 max-sm:basis-full">
                    <h2 id="cara-judul" className={judulBagian}>
                        Pengaduan Anda tidak hilang begitu saja
                    </h2>
                    <ol className="flex flex-col gap-6">
                        {langkah.map(([judul, isi], i) => (
                            <li key={judul} className="flex gap-4.5">
                                <span aria-hidden="true" className="w-[34px] shrink-0 font-judul text-[34px] leading-none font-extrabold text-pengaduan-700">
                                    {i + 1}
                                </span>
                                <div>
                                    <h3 className="text-[19px] font-bold">{judul}</h3>
                                    <p className="text-redup">{isi}</p>
                                </div>
                            </li>
                        ))}
                    </ol>
                </div>
                <ContohLacak />
            </div>
        </section>
    );
}

const perlindungan = [
    ['Nama dan kontak disandikan', 'Identitas disimpan terenkripsi dan tidak tampil di halaman Lacak.'],
    ['Dibaca petugas terkait saja', 'Petugas unit hanya melihat pengaduan untuk unitnya.'],
    ['Setiap pembukaan tercatat', 'Catatannya tidak bisa diubah atau dihapus oleh siapa pun.'],
    ['Tanpa pelacak iklan', 'Situs ini tidak memakai cookie iklan atau analitik pihak ketiga.'],
];

function Perlindungan() {
    return (
        <section aria-labelledby="aman" className={`${wadah} flex flex-col gap-10 py-14 lg:py-[100px]`}>
            <div className="flex max-w-[720px] flex-col gap-4">
                <h2 id="aman" className={judulBagian}>
                    Mengadu tidak akan merugikan Anda atau anak Anda
                </h2>
                <p className="text-[19px] text-redup">Yayasan melarang tindakan balasan terhadap siapa pun yang mengadu dengan iktikad baik.</p>
            </div>
            <dl className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,250px),1fr))] gap-x-10 gap-y-7">
                {perlindungan.map(([judul, isi]) => (
                    <div key={judul} className="border-t-2 border-pengaduan-700 pt-3.5">
                        <dt className="text-[19px] font-bold">{judul}</dt>
                        <dd className="mt-1.5 text-redup">{isi}</dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

function TanyaJawab({ tanyaJawab }) {
    if (tanyaJawab.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="tanya" className={`${wadah} flex flex-wrap items-start gap-x-[72px] gap-y-7 pb-14 lg:pb-[100px]`}>
            <div className="flex min-w-0 flex-[1_1_320px] flex-col items-start gap-3.5">
                <h2 id="tanya" className={judulBagian}>
                    Tanya jawab
                </h2>
                <Link href="/faq" className="inline-flex min-h-11 items-center font-bold text-pengaduan-700 underline underline-offset-4">
                    Lihat semua pertanyaan
                </Link>
            </div>
            <div className="min-w-0 flex-[2_1_560px] border-t-2 border-tinta max-sm:basis-full">
                {tanyaJawab.map((butir, i) => (
                    <details key={butir.pertanyaan} open={i === 0} className="border-b border-garis py-2">
                        <summary className="min-h-11 cursor-pointer py-2.5 text-[19px] font-bold">{butir.pertanyaan}</summary>
                        <div className="mb-3.5">
                            <TeksBerparagraf teks={butir.jawaban} />
                        </div>
                    </details>
                ))}
            </div>
        </section>
    );
}

/*
 * H-01 Beranda (US-01, F-01), redesign 25-12: pelapor langsung memilih unit atau memasukkan kode lacak. Sejak revisi
 * 20-11 hanya untuk Pengaduan; kanal internal tidak disebut di halaman publik. Angka dan kontak tidak ditanam di kode:
 * unit, kategori, dan kontak darurat dari basis data, target dari SLA kategori, tanya jawab dari Pengaturan.
 */
export default function Beranda({ unit = [], kategori = [], kontakDarurat, unitTanpaKontakDarurat = [], kontakDaruratCadangan, targetPengaduan, tanyaJawab = [] }) {
    return (
        <PublicLayout polos>
            <Head title="Beranda" />
            <Hero unit={unit} targetPengaduan={targetPengaduan} />
            <Darurat kontakDarurat={kontakDarurat} unitTanpaKontakDarurat={unitTanpaKontakDarurat} kontakDaruratCadangan={kontakDaruratCadangan} />
            {kategori.length > 0 && <YangBisaDiadukan kategori={kategori} targetPengaduan={targetPengaduan} />}
            <CaraKerja />
            <Perlindungan />
            <TanyaJawab tanyaJawab={tanyaJawab} />
        </PublicLayout>
    );
}
