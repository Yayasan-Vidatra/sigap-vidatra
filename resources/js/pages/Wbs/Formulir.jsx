import { Head, Link, useHttp } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import Altcha from '../../components/Altcha';
import Centang from '../../components/Centang';
import KartuKode from '../../components/KartuKode';
import KontakBantuan from '../../components/KontakBantuan';
import KontakDarurat from '../../components/KontakDarurat';
import { Langkah, PenandaLangkah, TombolLangkah, fokusGalatPertama, useLangkah } from '../../components/Langkah';
import Pilihan from '../../components/Pilihan';
import TautanDrive from '../../components/TautanDrive';
import UnggahLampiran from '../../components/UnggahLampiran';
import PublicLayout, { Kolom, Tombol, gayaIsian, judulHalaman, judulLangkah } from '../../layouts/PublicLayout';

/*
 * H-04 Formulir WBS (US-05, UC-02, F-03) dan H-05 Bukti Lapor WBS (US-07). Sejak redesign 25-12 berbentuk lima langkah
 * (Jenis, Terlapor, Kejadian, Bukti, Identitas) dengan komponen yang sama dengan Formulir Pengaduan, berwarna WBS.
 *
 * Tanpa draf: isian hanya ada di memori halaman, tidak di localStorage atau riwayat browser. Kiriman memakai
 * permintaan HTTP biasa (useHttp) ke /wbs/lapor yang berjalan tanpa sesi dan cookie; pengganti CSRF adalah
 * token formulir bertanda tangan (diperbarui berkala selama halaman terbuka) dan ALTCHA. Jawaban server berisi kode lacak yang ditampilkan sekali; kode tidak pernah masuk URL.
 *
 * Revisi 20-11: tidak anonim (nama, surel, HP/WA wajib; media sosial opsional), kedudukan "Lain-lain" dengan
 * isian wajib, berkas ZIP, dan tautan Google Drive.
 */
const isianAwal = {
    nama: '',
    email: '',
    no_hp: '',
    media_sosial: '',
    kategori_id: '',
    unit_id: '',
    terlapor: [{ nama: '', jabatan: '' }],
    kedudukan_terlapor: '',
    kedudukan_lain: '',
    judul: '',
    kronologi: '',
    waktu_kejadian: '',
    lokasi: '',
    saksi: '',
    lampiran: [],
    tautan: [],
    setuju_tautan: false,
    pin: '',
    pin_confirmation: '',
    situs_web: '',
    altcha: '',
};

const kisi = 'grid grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] gap-4';

function polaKataKunci(kataKunci) {
    if (kataKunci.length === 0) {
        return null;
    }

    const daftar = kataKunci.map((kata) => kata.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|');

    return new RegExp(`(^|[^\\p{L}\\p{N}])(${daftar})(?:nya|lah|kah|pun)?(?=$|[^\\p{L}\\p{N}])`, 'iu');
}

/** Kolom di setiap langkah; dipakai untuk membuka langkah yang isiannya ditolak server. */
const KOLOM_LANGKAH = [
    ['kategori_id', 'unit_id'],
    ['kedudukan_terlapor', 'kedudukan_lain', 'terlapor'],
    ['judul', 'kronologi', 'waktu_kejadian', 'lokasi', 'saksi'],
    ['lampiran', 'tautan', 'setuju_tautan'],
    ['nama', 'email', 'no_hp', 'media_sosial', 'pin', 'pin_confirmation', 'situs_web', 'altcha', 'token'],
];

const NAMA_LANGKAH = ['Jenis', 'Terlapor', 'Kejadian', 'Bukti', 'Identitas'];

/** Pemeriksaan cepat sebelum pindah langkah; server tetap memeriksa semua isian (StoreWbsRequest). */
function periksaLangkah(nomor, data) {
    const galat = {};

    if (nomor === 0) {
        if (!data.kategori_id) galat.kategori_id = 'Pilih jenis pelanggaran.';
        if (!data.unit_id) galat.unit_id = 'Pilih tempat kejadian.';
    }

    if (nomor === 1) {
        if (!data.kedudukan_terlapor) galat.kedudukan_terlapor = 'Pilih kedudukan orang yang Anda laporkan.';
        if (data.kedudukan_terlapor === 'lain_lain' && data.kedudukan_lain.trim() === '') galat.kedudukan_lain = 'Sebutkan kedudukannya.';
        data.terlapor.forEach((item, i) => {
            if (item.nama.trim() === '') galat[`terlapor.${i}.nama`] = 'Isi nama, ciri, atau sebutannya.';
        });
    }

    if (nomor === 2) {
        if (data.judul.trim() === '') galat.judul = 'Isi judul singkat.';
        if (data.kronologi.trim().length < 20) galat.kronologi = 'Ceritakan sedikit lebih rinci, paling sedikit 20 karakter.';
    }

    return galat;
}

/*
 * Token formulir baru diminta berkala tanpa cookie (credentials: 'omit'), agar halaman yang lama terbuka tetap
 * bisa mengirim.
 */
function useTokenFormulir(tokenAwal, masaTokenMenit) {
    const token = useRef(tokenAwal);

    async function perbarui() {
        try {
            const jawaban = await fetch('/wbs/lapor/token', {
                credentials: 'omit',
                headers: { Accept: 'application/json' },
            });

            if (jawaban.ok) {
                const isi = await jawaban.json();
                token.current = isi.token;
            }
        } catch {
            // Koneksi terputus; dicoba lagi pada putaran berikutnya.
        }
    }

    useEffect(() => {
        const pewaktu = window.setInterval(perbarui, Math.max(1, Math.floor(masaTokenMenit / 3)) * 60 * 1000);

        return () => window.clearInterval(pewaktu);
    }, [masaTokenMenit]);

    return { ambil: () => token.current, perbarui };
}

function PesanKekerasan(props) {
    return (
        <div role="status" className="flex flex-col gap-2 rounded-xl bg-darurat-50 px-5 py-4.5 text-base text-darurat-900">
            <p className="font-bold">Laporan menyangkut kekerasan di sekolah?</p>
            <p>
                Laporan kekerasan (perundungan, kekerasan fisik, psikis, seksual) akan diteruskan ke Kepala Sekolah terkait selaku
                penanggung jawab BSAN, atau langsung ke Pokja BSAN bila Kepala Sekolah terlibat. Anda tetap bisa mengirim laporan ini,
                tanpa perlu kontak orang tua/wali.
            </p>
            <p>Bila menyangkut keselamatan siswa, segera minta bantuan:</p>
            <KontakDarurat {...props} />
        </div>
    );
}

/*
 * H-05 Bukti Lapor WBS: kode lacak tampil sekali dari memori halaman. PDF diunduh lewat token sekali pakai
 * yang dikirim di badan POST, tanpa cookie, lalu disimpan dari blob agar halaman ini tidak berpindah.
 */
function BuktiLaporWbs({ kodeLacak, tokenPdf, masaUnduhPdfMenit, lampiran, jumlahTautan = 0, penelaah, targetTelaah }) {
    const [pdf, setPdf] = useState({ status: 'siap', pesan: null });

    useEffect(() => {
        function peringatkan(event) {
            event.preventDefault();
            event.returnValue = '';
        }

        window.addEventListener('beforeunload', peringatkan);

        return () => window.removeEventListener('beforeunload', peringatkan);
    }, []);

    async function unduhPdf() {
        setPdf({ status: 'mengunduh', pesan: null });

        try {
            const jawaban = await fetch('/wbs/bukti/pdf', {
                method: 'POST',
                credentials: 'omit',
                headers: { 'Content-Type': 'application/json', Accept: 'application/pdf, application/json' },
                body: JSON.stringify({ token: tokenPdf }),
            });

            if (!jawaban.ok) {
                const isi = await jawaban.json().catch(() => ({}));
                setPdf({ status: 'gagal', pesan: isi.message ?? 'PDF tidak dapat diunduh. Catat kode lacak di layar.' });

                return;
            }

            const tautan = document.createElement('a');
            tautan.href = URL.createObjectURL(await jawaban.blob());
            tautan.download = 'bukti-lapor-sigap.pdf';
            document.body.appendChild(tautan);
            tautan.click();
            tautan.remove();
            window.setTimeout(() => URL.revokeObjectURL(tautan.href), 10000);
            setPdf({ status: 'selesai', pesan: null });
        } catch {
            setPdf({ status: 'siap', pesan: 'Koneksi terputus. Coba unduh lagi.' });
        }
    }

    return (
        <section className="mx-auto flex max-w-[720px] flex-col gap-6 rounded-2xl bg-white p-6 sm:p-12">
            <div className="flex flex-col gap-2.5">
                <h1 className={judulHalaman}>Laporan Anda sudah diterima</h1>
                <p role="alert" className="text-[19px]">
                    <strong>Simpan kode ini sekarang.</strong> Kode hanya tampil sekali dan tidak bisa dipulihkan.
                </p>
            </div>
            <KartuKode kode={kodeLacak} wbs>
                <Tombol varian="wbsBiru" onClick={unduhPdf} disabled={pdf.status !== 'siap'} className="min-h-14! flex-[1_1_200px]">
                    {pdf.status === 'mengunduh' ? 'Mengunduh…' : pdf.status === 'selesai' ? 'PDF sudah diunduh' : 'Unduh bukti lapor (PDF)'}
                </Tombol>
            </KartuKode>
            {pdf.pesan && (
                <p role="alert" className="text-base font-semibold text-darurat-700">
                    {pdf.pesan}
                </p>
            )}
            <p className="-mt-2 text-base text-redup">
                PDF hanya bisa diunduh satu kali, paling lama {masaUnduhPdfMenit} menit setelah laporan dikirim. PIN Anda tidak tercantum di PDF, jadi ingat
                PIN itu.
            </p>
            <div>
                <h2 className="mb-2 text-[19px] font-bold">Berikutnya</h2>
                <ol className="flex list-decimal flex-col gap-2 pl-5.5 text-redup">
                    <li>
                        {penelaah} menelaah laporan dalam {targetTelaah} hari kerja.
                    </li>
                    <li>
                        Pertanyaan untuk Anda muncul di halaman{' '}
                        <Link href="/wbs/lacak" className="font-semibold text-wbs-600 underline underline-offset-4">
                            Lacak
                        </Link>{' '}
                        (/wbs/lacak), bukan lewat surel. Periksa secara berkala.
                    </li>
                </ol>
            </div>
            {jumlahTautan > 0 && (
                <p className="text-redup">{jumlahTautan} tautan Google Drive terkirim. Jangan hapus berkas atau cabut aksesnya sebelum laporan selesai.</p>
            )}
            {lampiran.length > 0 && (
                <div>
                    <h2 className="mb-2 text-[19px] font-bold">Lampiran terkirim</h2>
                    <ul className="flex list-disc flex-col gap-1 pl-5.5 break-words text-redup">
                        {lampiran.map((nama) => (
                            <li key={nama}>{nama}</li>
                        ))}
                    </ul>
                    <p className="mt-2 text-base text-redup">
                        Lampiran sedang diperiksa keamanannya dan dihapus metadatanya. Bila ada berkas yang tidak dapat diterima, pemberitahuannya tampil di
                        halaman Lacak.
                    </p>
                </div>
            )}
        </section>
    );
}

function Samping({ penelaahan, kontakBantuan }) {
    return (
        <aside className="flex min-w-0 flex-[1_1_270px] flex-col gap-7 text-base">
            <div aria-live="polite" className="rounded-xl bg-wbs-700 p-5.5 text-white">
                {penelaahan ? (
                    <>
                        <span className="text-wbs-200">Laporan ini ditelaah oleh</span>
                        <strong className="mt-0.5 block font-judul text-2xl leading-tight">{penelaahan.penelaah}</strong>
                        <p className="mt-3 text-wbs-200">Tidak bisa membuka: {penelaahan.tertutup}.</p>
                    </>
                ) : (
                    <>
                        <strong className="block font-judul text-2xl leading-tight">Siapa yang menelaah?</strong>
                        <p className="mt-2 text-wbs-200">Mengikuti kedudukan orang yang Anda laporkan. Anda memilihnya di langkah 2.</p>
                    </>
                )}
            </div>
            <div>
                <h2 className="mb-2.5 text-lg font-bold">Di halaman ini</h2>
                <ul className="flex list-disc flex-col gap-1.5 pl-5 text-redup">
                    <li>Alamat IP tidak dicatat dan tidak ada cookie.</li>
                    <li>Isian tidak disimpan di perangkat Anda.</li>
                    <li>Identitas, cerita, dan bukti disimpan terenkripsi.</li>
                </ul>
            </div>
            <KontakBantuan kontak={kontakBantuan} />
        </aside>
    );
}

export default function Formulir(props) {
    const { token, masaTokenMenit, unit, kategori, kedudukan, penelaahan, kontakDarurat, kontakDaruratCadangan, targetTelaah, onKeluar } = props;
    const { kataKunciKekerasan, maksTerlapor, aturanLampiran, jumlahUnitSekolah, maksTautan } = props;
    const form = useHttp(isianAwal);
    const { data, setData, processing } = form;
    const [galatLangkah, setGalatLangkah] = useState({});
    const errors = { ...form.errors, ...galatLangkah };
    const { langkah, terjauh, terakhir, buka, bukaGalat } = useLangkah(KOLOM_LANGKAH);
    const tokenFormulir = useTokenFormulir(token, masaTokenMenit);
    const [sedangMengunggah, setSedangMengunggah] = useState(false);
    const [kekerasanDipilih, setKekerasanDipilih] = useState(false);
    const [galatUmum, setGalatUmum] = useState(null);
    const [bukti, setBukti] = useState(null);
    const lainLain = data.kedudukan_terlapor === 'lain_lain';
    const penelaahanDipilih = penelaahan.find((item) => item.value === data.kedudukan_terlapor);
    const terisi = bukti === null && form.isDirty;
    const darurat = { kontakDarurat, jumlahUnit: jumlahUnitSekolah, kontakDaruratCadangan };

    const pola = useMemo(() => polaKataKunci(kataKunciKekerasan), [kataKunciKekerasan]);
    const tampilkanPesanKekerasan = kekerasanDipilih || (pola !== null && pola.test(`${data.judul} ${data.kronologi}`));

    // Isian tidak disimpan di mana pun, jadi browser bertanya dulu sebelum halaman ditutup atau dimuat ulang.
    useEffect(() => {
        if (!terisi) {
            return undefined;
        }

        function peringatkan(event) {
            event.preventDefault();
            event.returnValue = '';
        }

        window.addEventListener('beforeunload', peringatkan);

        return () => window.removeEventListener('beforeunload', peringatkan);
    }, [terisi]);

    function keluar() {
        if (!terisi || window.confirm('Keluar dari formulir? Isian Anda tidak disimpan dan akan hilang.')) {
            onKeluar();
        }
    }

    function hapusGalat(...kolom) {
        form.clearErrors(...kolom);
        setGalatLangkah((sebelum) => Object.fromEntries(Object.entries(sebelum).filter(([kunci]) => !kolom.includes(kunci))));
    }

    function isi(nama, nilai) {
        setData(nama, nilai);
        hapusGalat(nama);
    }

    function atur(nama) {
        return (e) => isi(nama, e.target.value);
    }

    function properti(nama, keterangan = false) {
        const dijelaskan = [errors[nama] ? `${nama}-galat` : null, keterangan ? `${nama}-keterangan` : null].filter(Boolean).join(' ');

        return {
            id: nama,
            name: nama,
            value: data[nama],
            onChange: atur(nama),
            'aria-invalid': errors[nama] ? true : undefined,
            'aria-describedby': dijelaskan || undefined,
        };
    }

    function ubahTerlapor(indeks, kolom, nilai) {
        setData(
            'terlapor',
            data.terlapor.map((item, i) => (i === indeks ? { ...item, [kolom]: nilai } : item)),
        );
        hapusGalat(`terlapor.${indeks}.${kolom}`);
    }

    function ubahJumlahTerlapor(terlapor) {
        setData('terlapor', terlapor);
        hapusGalat(...Object.keys(errors).filter((kunci) => kunci.startsWith('terlapor')));
    }

    function pindah(nomor) {
        // Mundur selalu boleh; maju hanya bila langkah sebelum tujuan sudah lengkap.
        for (let i = langkah; i < nomor; i++) {
            const galat = periksaLangkah(i, data);

            if (Object.keys(galat).length > 0) {
                setGalatLangkah(galat);
                buka(i);
                fokusGalatPertama();

                return;
            }
        }

        setGalatLangkah({});
        buka(nomor);
    }

    async function kirim(e) {
        e.preventDefault();

        if (!terakhir) {
            pindah(langkah + 1);

            return;
        }

        setGalatUmum(null);
        form.transform((isian) => ({
            ...isian,
            token: tokenFormulir.ambil(),
            kedudukan_lain: isian.kedudukan_terlapor === 'lain_lain' ? isian.kedudukan_lain : '',
            tautan: isian.tautan.filter((url) => url.trim() !== ''),
        }));

        try {
            const hasil = await form.post('/wbs/lapor', {
                onError: (galat) => {
                    if (galat.token) {
                        tokenFormulir.perbarui();
                    }

                    bukaGalat(galat);
                    fokusGalatPertama();
                },
                onHttpException: (jawaban) => {
                    setGalatUmum(
                        jawaban.status === 429
                            ? 'Terlalu banyak pengiriman dalam waktu singkat. Silakan coba lagi dalam satu menit.'
                            : 'Laporan belum terkirim karena gangguan. Isian Anda masih ada; silakan coba lagi.',
                    );
                },
                onNetworkError: () => {
                    setGalatUmum('Koneksi terputus. Isian Anda masih ada; silakan coba lagi.');
                },
            });

            // Galat validasi (422) tidak melempar; jawabannya kosong dan isian dibiarkan apa adanya.
            if (!hasil) {
                return;
            }

            form.reset();
            setBukti({ ...hasil, penelaah: penelaahanDipilih?.penelaah ?? 'Penelaah yang berwenang' });
            window.scrollTo(0, 0);
        } catch {
            // Galat sudah ditampilkan lewat errors atau galatUmum.
        }
    }

    if (bukti) {
        return (
            <PublicLayout formulir wbs>
                <Head title="Bukti Lapor" />
                <BuktiLaporWbs {...bukti} targetTelaah={targetTelaah} />
            </PublicLayout>
        );
    }

    const labelKirim = processing ? 'Mengirim…' : sedangMengunggah ? 'Menunggu unggahan…' : 'Kirim laporan';
    const adaGalatServer = Object.keys(form.errors).length > 0;

    return (
        <PublicLayout formulir wbs onKeluar={keluar}>
            <Head title="Formulir Pelaporan Pelanggaran" />

            <PenandaLangkah
                judul="Laporan"
                nama={NAMA_LANGKAH}
                langkah={langkah}
                terjauh={terjauh}
                onBuka={pindah}
                catatan="Isian tidak disimpan. Jangan muat ulang halaman."
                warna="wbs"
            />

            <div className="flex flex-wrap items-start gap-x-10 gap-y-7">
                <div className="flex min-w-0 flex-[999_1_560px] flex-col gap-4 max-sm:basis-full">
                    {(adaGalatServer || galatUmum) && (
                        <div role="alert" className="rounded-xl bg-darurat-50 p-4 text-base font-semibold text-darurat-900">
                            {galatUmum ?? form.errors.token ?? 'Ada isian yang perlu diperbaiki. Isian lain tidak hilang.'}
                        </div>
                    )}

                    <form onSubmit={kirim} noValidate autoComplete="off" className="flex flex-col gap-7 rounded-2xl bg-white p-5 sm:p-11">
                        <Langkah nomor={0} langkah={langkah}>
                            <h1 id="judul-langkah-0" tabIndex={-1} className={judulLangkah}>
                                Pelanggaran apa yang Anda ketahui?
                            </h1>
                            <Pilihan
                                nama="kategori_id"
                                label="Jenis pelanggaran"
                                kisi="satu"
                                warna="wbs"
                                pilihan={kategori.map((item) => ({ nilai: item.id, label: item.nama }))}
                                nilai={data.kategori_id}
                                onChange={(nilai) => isi('kategori_id', nilai)}
                                galat={errors.kategori_id}
                            />
                            <Kolom id="unit_id" label="Tempat kejadian" wajib galat={errors.unit_id}>
                                <select {...properti('unit_id')} className={gayaIsian}>
                                    <option value="">Pilih tempat kejadian</option>
                                    {unit.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.nama}
                                        </option>
                                    ))}
                                </select>
                            </Kolom>
                            <p className="text-base text-redup">
                                Keluhan layanan sekolah sebaiknya lewat{' '}
                                <Link href="/pengaduan" className="font-semibold text-wbs-600 underline underline-offset-4">
                                    Formulir Pengaduan
                                </Link>
                                .
                            </p>
                        </Langkah>

                        <Langkah nomor={1} langkah={langkah}>
                            <div className="flex flex-col gap-2">
                                <h1 id="judul-langkah-1" tabIndex={-1} className={judulLangkah}>
                                    Siapa yang Anda laporkan?
                                </h1>
                                <p className="text-redup">Kedudukannya menentukan siapa yang menelaah laporan.</p>
                            </div>
                            <Pilihan
                                nama="kedudukan_terlapor"
                                label="Kedudukan"
                                keterangan="Bila lebih dari satu orang, pilih yang tertinggi."
                                kisi="satu"
                                warna="wbs"
                                pilihan={kedudukan.map((item) => ({ nilai: item.value, label: item.label }))}
                                nilai={data.kedudukan_terlapor}
                                onChange={(nilai) => isi('kedudukan_terlapor', nilai)}
                                galat={errors.kedudukan_terlapor}
                            />
                            {lainLain && (
                                <Kolom id="kedudukan_lain" label="Sebutkan kedudukannya" wajib galat={errors.kedudukan_lain}>
                                    <input type="text" maxLength={100} placeholder="Contoh: petugas kantin, rekanan pengadaan" {...properti('kedudukan_lain')} className={gayaIsian} />
                                </Kolom>
                            )}
                            {data.terlapor.map((item, indeks) => {
                                const galatNama = errors[`terlapor.${indeks}.nama`];
                                const beberapa = data.terlapor.length > 1;

                                return (
                                    <div key={indeks} className={beberapa ? 'flex flex-col gap-3 border-t border-garis pt-5' : ''}>
                                        {beberapa && (
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-bold">Orang ke-{indeks + 1}</span>
                                                <button
                                                    type="button"
                                                    onClick={() => ubahJumlahTerlapor(data.terlapor.filter((_, i) => i !== indeks))}
                                                    className="inline-flex min-h-11 cursor-pointer items-center px-2 text-base font-semibold text-darurat-700 underline underline-offset-4"
                                                    aria-label={`Hapus orang ke-${indeks + 1}`}
                                                >
                                                    Hapus
                                                </button>
                                            </div>
                                        )}
                                        <div className={kisi}>
                                            <Kolom id={`terlapor-${indeks}-nama`} label="Nama" wajib galat={galatNama}>
                                                <input
                                                    type="text"
                                                    id={`terlapor-${indeks}-nama`}
                                                    maxLength={150}
                                                    placeholder="Atau ciri dan sebutannya"
                                                    value={item.nama}
                                                    onChange={(e) => ubahTerlapor(indeks, 'nama', e.target.value)}
                                                    aria-invalid={galatNama ? true : undefined}
                                                    aria-describedby={galatNama ? `terlapor-${indeks}-nama-galat` : undefined}
                                                    className={gayaIsian}
                                                />
                                            </Kolom>
                                            <Kolom id={`terlapor-${indeks}-jabatan`} label="Jabatan" opsional="bila tahu" galat={errors[`terlapor.${indeks}.jabatan`]}>
                                                <input
                                                    type="text"
                                                    id={`terlapor-${indeks}-jabatan`}
                                                    maxLength={150}
                                                    value={item.jabatan}
                                                    onChange={(e) => ubahTerlapor(indeks, 'jabatan', e.target.value)}
                                                    className={gayaIsian}
                                                />
                                            </Kolom>
                                        </div>
                                    </div>
                                );
                            })}
                            {errors.terlapor && <p className="text-base font-semibold text-darurat-700">{errors.terlapor}</p>}
                            {data.terlapor.length < maksTerlapor && (
                                <button
                                    type="button"
                                    onClick={() => ubahJumlahTerlapor([...data.terlapor, { nama: '', jabatan: '' }])}
                                    className="inline-flex min-h-11 cursor-pointer items-center self-start font-bold text-wbs-600 underline underline-offset-4"
                                >
                                    Tambah orang lain
                                </button>
                            )}
                        </Langkah>

                        <Langkah nomor={2} langkah={langkah}>
                            <h1 id="judul-langkah-2" tabIndex={-1} className={judulLangkah}>
                                Ceritakan kejadiannya
                            </h1>
                            <Kolom id="judul" label="Judul singkat" wajib galat={errors.judul}>
                                <input type="text" maxLength={200} {...properti('judul')} className={gayaIsian} />
                            </Kolom>
                            <Kolom
                                id="kronologi"
                                label="Apa yang terjadi"
                                wajib
                                keterangan="Bagaimana caranya, dan mengapa Anda menduga ini pelanggaran. Sebutkan nilai uang atau dokumen bila ada."
                                galat={errors.kronologi}
                            >
                                <textarea rows={7} maxLength={5000} {...properti('kronologi', true)} className={`${gayaIsian} resize-y leading-normal`} />
                            </Kolom>
                            <div className={kisi}>
                                <Kolom id="waktu_kejadian" label="Kapan" opsional="bila tahu" galat={errors.waktu_kejadian}>
                                    <input type="datetime-local" {...properti('waktu_kejadian')} className={gayaIsian} />
                                </Kolom>
                                <Kolom id="lokasi" label="Di mana" opsional="bila tahu" galat={errors.lokasi}>
                                    <input type="text" maxLength={200} {...properti('lokasi')} className={gayaIsian} />
                                </Kolom>
                            </div>
                            <Kolom id="saksi" label="Siapa lagi yang mengetahui" opsional="boleh kosong" galat={errors.saksi}>
                                <textarea rows={2} maxLength={1000} {...properti('saksi')} className={`${gayaIsian} resize-y leading-normal`} />
                            </Kolom>
                            <Centang id="menyangkut_kekerasan" warna="wbs" checked={kekerasanDipilih} onChange={(e) => setKekerasanDipilih(e.target.checked)}>
                                Laporan ini menyangkut kekerasan di sekolah
                            </Centang>
                            {tampilkanPesanKekerasan && <PesanKekerasan {...darurat} />}
                        </Langkah>

                        <Langkah nomor={3} langkah={langkah}>
                            <div className="flex flex-col gap-2">
                                <h1 id="judul-langkah-3" tabIndex={-1} className={judulLangkah}>
                                    Ada bukti yang bisa dilampirkan?
                                </h1>
                                <p className="text-redup">Boleh dilewati. Bukti juga bisa disusulkan lewat halaman Lacak.</p>
                            </div>
                            <UnggahLampiran
                                kanal="wbs"
                                aturan={aturanLampiran}
                                ambilToken={tokenFormulir.ambil}
                                onChange={(id, berjalan) => {
                                    setData('lampiran', id);
                                    setSedangMengunggah(berjalan);
                                }}
                                galat={errors.lampiran}
                            />
                            <p className="rounded-xl bg-wbs-100 px-5 py-4.5">
                                Lokasi, perangkat, dan nama pembuat dihapus dari berkas secara otomatis, lalu isinya disimpan terenkripsi.{' '}
                                <strong>Berkas di dalam ZIP tidak dibersihkan.</strong>
                            </p>
                            <TautanDrive
                                warna="wbs"
                                tautan={data.tautan}
                                setuju={data.setuju_tautan}
                                maks={maksTautan}
                                berbagi={props.berbagiDrive}
                                galat={errors}
                                onChange={(tautan, setuju) => setData((sebelum) => ({ ...sebelum, tautan, setuju_tautan: setuju }))}
                            />
                        </Langkah>

                        <Langkah nomor={4} langkah={langkah}>
                            <div className="flex flex-col gap-2">
                                <h1 id="judul-langkah-4" tabIndex={-1} className={judulLangkah}>
                                    Identitas dan PIN Anda
                                </h1>
                                <p className="text-redup">
                                    Identitas Anda dirahasiakan dan hanya dibuka oleh penelaah yang berwenang. Setiap pembukaan tercatat. Kami tidak mengirim
                                    surel otomatis.
                                </p>
                            </div>
                            <Kolom id="nama" label="Nama lengkap" wajib galat={errors.nama}>
                                <input type="text" autoComplete="off" maxLength={150} {...properti('nama')} className={gayaIsian} />
                            </Kolom>
                            <div className={kisi}>
                                <Kolom id="email" label="Surel" wajib galat={errors.email}>
                                    <input type="email" autoComplete="off" {...properti('email')} className={gayaIsian} />
                                </Kolom>
                                <Kolom id="no_hp" label="Nomor HP/WhatsApp" wajib galat={errors.no_hp}>
                                    <input type="tel" autoComplete="off" {...properti('no_hp')} className={gayaIsian} />
                                </Kolom>
                            </div>
                            <Kolom id="media_sosial" label="Media sosial" opsional="boleh kosong" galat={errors.media_sosial}>
                                <input type="text" maxLength={150} autoComplete="off" placeholder="Contoh: IG @nama" {...properti('media_sosial')} className={gayaIsian} />
                            </Kolom>

                            <div role="group" aria-labelledby="judul-pin" className="flex flex-col gap-3.5 rounded-xl bg-wbs-100 p-5 sm:p-5.5">
                                <h2 id="judul-pin" className="text-xl font-bold">
                                    Buat PIN 6 angka
                                </h2>
                                <p className="text-redup">PIN dipakai bersama kode lacak dan tidak bisa dipulihkan. Hindari tanggal lahir atau angka berurutan.</p>
                                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,160px),1fr))] gap-4">
                                    <Kolom id="pin" label="PIN" wajib galat={errors.pin}>
                                        <input type="password" inputMode="numeric" maxLength={6} autoComplete="new-password" {...properti('pin')} className={gayaIsian} />
                                    </Kolom>
                                    <Kolom id="pin_confirmation" label="Ulangi PIN" wajib galat={errors.pin_confirmation}>
                                        <input
                                            type="password"
                                            inputMode="numeric"
                                            maxLength={6}
                                            autoComplete="new-password"
                                            {...properti('pin_confirmation')}
                                            className={gayaIsian}
                                        />
                                    </Kolom>
                                </div>
                            </div>

                            {/* Honeypot: tidak terlihat oleh manusia, biasanya diisi bot. */}
                            <div aria-hidden="true" className="absolute -left-[9999px] h-px w-px overflow-hidden">
                                <label htmlFor="situs_web">Situs web</label>
                                <input type="text" id="situs_web" tabIndex={-1} autoComplete="off" {...properti('situs_web')} />
                            </div>

                            <Altcha onChange={(payload) => isi('altcha', payload)} galat={errors.altcha} />
                        </Langkah>

                        <TombolLangkah
                            langkah={langkah}
                            onMundur={() => pindah(langkah - 1)}
                            labelMaju={terakhir ? labelKirim : 'Lanjut'}
                            nonaktif={terakhir && (processing || sedangMengunggah)}
                            warna="wbs"
                        />
                    </form>
                </div>

                <Samping penelaahan={penelaahanDipilih} kontakBantuan={props.kontakBantuan ?? null} />
            </div>
        </PublicLayout>
    );
}
