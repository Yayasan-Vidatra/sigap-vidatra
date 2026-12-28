import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Altcha from '../../components/Altcha';
import Centang from '../../components/Centang';
import KontakBantuan from '../../components/KontakBantuan';
import { NomorDarurat } from '../../components/KontakDarurat';
import { Langkah, PenandaLangkah, TombolLangkah, fokusGalatPertama, useLangkah } from '../../components/Langkah';
import Pilihan from '../../components/Pilihan';
import TautanDrive from '../../components/TautanDrive';
import UnggahLampiran from '../../components/UnggahLampiran';
import PublicLayout, { Kolom, Tombol, gayaIsian, judulLangkah } from '../../layouts/PublicLayout';
import { contohKategori } from '../../lib/contohKategori';

/*
 * Draf otomatis Formulir Pengaduan (US-02). Lampiran, tautan Google Drive, dan persetujuan tidak ikut disimpan.
 */
const KUNCI_DRAF = 'sigap.draf-pengaduan.v1';
const KOLOM_TANPA_DRAF = ['situs_web', 'setuju_ketentuan', 'persetujuan_orang_tua', 'altcha', 'lampiran', 'tautan', 'setuju_tautan'];

function bacaDraf() {
    try {
        const teks = window.localStorage.getItem(KUNCI_DRAF);
        return teks ? JSON.parse(teks) : null;
    } catch {
        return null;
    }
}

/** Menyimpan draf; mengembalikan true bila ada isian yang tersimpan. */
function simpanDraf(data) {
    try {
        const isian = Object.fromEntries(Object.entries(data).filter(([kolom]) => !KOLOM_TANPA_DRAF.includes(kolom)));
        const kosong = Object.values(isian).every((nilai) => nilai === '' || nilai === false || (Array.isArray(nilai) && nilai.length === 0));

        if (kosong) {
            window.localStorage.removeItem(KUNCI_DRAF);
            return false;
        }

        window.localStorage.setItem(KUNCI_DRAF, JSON.stringify(isian));
        return true;
    } catch {
        // Penyimpanan browser tidak tersedia (mode privat atau diblokir); formulir tetap bisa dipakai.
        return false;
    }
}

function hapusDraf() {
    try {
        window.localStorage.removeItem(KUNCI_DRAF);
    } catch {
        // Abaikan; tidak ada draf yang bisa dihapus.
    }
}

function rentang(nilai) {
    if (nilai.length === 0) {
        return null;
    }

    const min = Math.min(...nilai);
    const maks = Math.max(...nilai);

    return min === maks ? `${min}` : `${min}–${maks}`;
}

const angka = new Intl.NumberFormat('id-ID');

const isianAwal = {
    unit_id: '',
    kategori_id: '',
    jenis_pelapor: '',
    nama: '',
    email: '',
    no_hp: '',
    kontak_orang_tua: '',
    persetujuan_orang_tua: false,
    judul: '',
    kronologi: '',
    waktu_kejadian: '',
    lokasi: '',
    jabatan_pihak_dikeluhkan: '',
    setuju_ketentuan: false,
    situs_web: '',
    altcha: '',
    lampiran: [],
    tautan: [],
    setuju_tautan: false,
};

/** Kolom di setiap langkah; dipakai untuk membuka langkah yang isiannya ditolak server. */
const KOLOM_LANGKAH = [
    ['unit_id', 'kategori_id'],
    ['judul', 'kronologi', 'waktu_kejadian', 'lokasi', 'jabatan_pihak_dikeluhkan'],
    ['lampiran', 'tautan', 'setuju_tautan'],
    ['jenis_pelapor', 'nama', 'email', 'no_hp', 'kontak_orang_tua', 'persetujuan_orang_tua', 'setuju_ketentuan', 'situs_web', 'altcha', 'kirim'],
];

const NAMA_LANGKAH = ['Perihal', 'Cerita', 'Lampiran', 'Kontak'];

/**
 * Pemeriksaan cepat sebelum pindah langkah, agar pelapor tidak baru tahu di akhir. Server tetap memeriksa semua isian
 * (StorePengaduanRequest).
 */
function periksaLangkah(nomor, data) {
    const galat = {};

    if (nomor === 0) {
        if (!data.unit_id) galat.unit_id = 'Pilih unit yang diadukan.';
        if (!data.kategori_id) galat.kategori_id = 'Pilih kategori pengaduan.';
    }

    if (nomor === 1) {
        if (data.judul.trim() === '') galat.judul = 'Isi judul singkat.';
        if (data.kronologi.trim().length < 20) galat.kronologi = 'Ceritakan sedikit lebih rinci, paling sedikit 20 karakter.';
    }

    return galat;
}

/** Unit atau kategori yang sudah dipilih di Beranda (/pengaduan?unit=1 atau ?kategori=3); nilai lain diabaikan. */
function pilihanDariAlamat(url, unit, kategori) {
    const alamat = new URLSearchParams(url.split('?')[1] ?? '');
    const cocok = (daftar, nilai) => daftar.find((item) => String(item.id) === nilai)?.id;
    const idUnit = cocok(unit, alamat.get('unit'));
    const idKategori = cocok(kategori, alamat.get('kategori'));

    return { ...(idUnit ? { unit_id: idUnit } : {}), ...(idKategori ? { kategori_id: idKategori } : {}) };
}

function Baris({ label, children }) {
    return (
        <div className="flex justify-between gap-4 border-t border-pengaduan-200 py-2.5">
            <dt className="text-redup">{label}</dt>
            <dd className="text-right font-semibold">{children}</dd>
        </div>
    );
}

function Samping({ unitDipilih, kategoriDipilih, unit, kategori, kontakDaruratCadangan, kontakBantuan }) {
    const terpilih = kategoriDipilih ? [kategoriDipilih] : kategori;
    const tanggapan = rentang(terpilih.map((item) => item.sla_tanggapan_hari));
    const selesai = rentang(terpilih.map((item) => item.sla_hari));
    const kontak = unitDipilih ? (unitDipilih.kontak_darurat ? [unitDipilih] : []) : unit.filter((item) => item.kontak_darurat);

    return (
        <aside className="flex min-w-0 flex-[1_1_270px] flex-col gap-7 text-base">
            <div>
                <h2 className="mb-2.5 text-lg font-bold">Pengaduan Anda</h2>
                <dl aria-live="polite">
                    <Baris label="Unit">{unitDipilih?.nama ?? 'Belum dipilih'}</Baris>
                    <Baris label="Kategori">{kategoriDipilih?.nama ?? 'Belum dipilih'}</Baris>
                    {tanggapan && <Baris label="Diperiksa dalam">{tanggapan} hari kerja</Baris>}
                    {selesai && <Baris label="Selesai paling lama">{selesai} hari kerja</Baris>}
                </dl>
            </div>
            {/* Kontak dari Pengaturan; bila unit belum punya kontak darurat, kalimat cadangan dari server. */}
            <div className="rounded-xl bg-darurat-50 px-5 py-4.5 text-darurat-900">
                <h2 className="mb-1 text-lg font-bold">Menyangkut keselamatan siswa?</h2>
                <p>Jangan menunggu formulir.</p>
                {kontak.map((item) => (
                    <p key={item.id}>
                        Telepon {item.nama}: <NomorDarurat kontak={item.kontak_darurat} />
                    </p>
                ))}
                {(kontak.length === 0 || (!unitDipilih && kontak.length < unit.length)) && (
                    <p>{kontak.length > 0 ? `Unit lain: ${kontakDaruratCadangan.charAt(0).toLowerCase()}${kontakDaruratCadangan.slice(1)}` : kontakDaruratCadangan}</p>
                )}
            </div>
            <KontakBantuan kontak={kontakBantuan} />
        </aside>
    );
}

/*
 * H-02 Formulir Pengaduan (US-02, US-03, US-04), redesign 25-12: empat langkah pendek (Perihal, Cerita, Lampiran,
 * Kontak). Target waktu dan kontak darurat dari props (SLA kategori dan Pengaturan), mengikuti unit dan kategori yang
 * dipilih.
 */
export default function Formulir({ unit, kategori, jenisPelapor, aturanLampiran, maksKronologi, kontakDaruratCadangan, maksTautan = 5, kontakBantuan = null, berbagiDrive }) {
    // Alamat dari Inertia, bukan window.location yang baru berubah setelah halaman terpasang.
    const { url } = usePage();
    const [sedangMengunggah, setSedangMengunggah] = useState(false);
    const form = useForm(isianAwal);
    const { data, processing } = form;
    const [galatLangkah, setGalatLangkah] = useState({});
    const errors = { ...form.errors, ...galatLangkah };
    const { langkah, terjauh, terakhir, buka, bukaGalat } = useLangkah(KOLOM_LANGKAH);
    const siswa = data.jenis_pelapor === 'siswa';
    const [drafDipulihkan, setDrafDipulihkan] = useState(false);
    const [adaDraf, setAdaDraf] = useState(false);
    const drafSiap = useRef(false);

    useEffect(() => {
        const draf = bacaDraf();
        const pilihan = pilihanDariAlamat(url, unit, kategori);

        if (draf) {
            const kolomDikenal = Object.keys(isianAwal).filter((kolom) => !KOLOM_TANPA_DRAF.includes(kolom));
            form.setData({
                ...isianAwal,
                ...Object.fromEntries(kolomDikenal.filter((kolom) => kolom in draf).map((kolom) => [kolom, draf[kolom]])),
                ...pilihan,
            });
            setDrafDipulihkan(true);
            setAdaDraf(true);
        } else if (Object.keys(pilihan).length > 0) {
            form.setData({ ...isianAwal, ...pilihan });
        }

        drafSiap.current = true;
    }, []);

    useEffect(() => {
        if (!drafSiap.current) {
            return undefined;
        }

        const jeda = setTimeout(() => setAdaDraf(simpanDraf(data)), 600);

        return () => clearTimeout(jeda);
    }, [data]);

    const kategoriDipilih = kategori.find((item) => String(item.id) === String(data.kategori_id));
    const unitDipilih = unit.find((item) => String(item.id) === String(data.unit_id));

    function buangDraf() {
        hapusDraf();
        form.setData(isianAwal);
        form.clearErrors();
        setGalatLangkah({});
        setDrafDipulihkan(false);
        setAdaDraf(false);
        buka(0);
    }

    function isi(nama, nilai) {
        form.setData(nama, nilai);
        form.clearErrors(nama);
        setGalatLangkah(({ [nama]: _, ...sisa }) => sisa);
    }

    function atur(nama) {
        return (e) => isi(nama, e.target.type === 'checkbox' ? e.target.checked : e.target.value);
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

    function kirim(e) {
        e.preventDefault();

        if (!terakhir) {
            pindah(langkah + 1);

            return;
        }

        // Isian tautan yang dibiarkan kosong tidak ikut dikirim.
        form.transform((isian) => ({ ...isian, tautan: isian.tautan.filter((url) => url.trim() !== '') }));
        form.post('/pengaduan', {
            preserveScroll: true,
            onSuccess: () => hapusDraf(),
            onError: (galat) => {
                bukaGalat(galat);
                fokusGalatPertama();
            },
        });
    }

    const labelKirim = processing ? 'Mengirim…' : sedangMengunggah ? 'Menunggu unggahan…' : 'Kirim pengaduan';

    return (
        <PublicLayout formulir>
            <Head title="Formulir Pengaduan" />

            <PenandaLangkah
                judul="Pengaduan"
                nama={NAMA_LANGKAH}
                langkah={langkah}
                terjauh={terjauh}
                onBuka={pindah}
                catatan={adaDraf ? 'Draf tersimpan di perangkat ini' : null}
            />

            <div className="flex flex-wrap items-start gap-x-10 gap-y-7">
                <div className="flex min-w-0 flex-[999_1_560px] flex-col gap-4 max-sm:basis-full">
                    {drafDipulihkan && langkah === 0 && (
                        <div className="flex flex-col gap-3 rounded-xl border border-pengaduan-200 bg-white p-4 text-base text-redup sm:flex-row sm:items-center sm:justify-between">
                            <p>Isian sebelumnya dipulihkan. Hapus draf bila perangkat ini dipakai bersama.</p>
                            <Tombol varian="garis" onClick={buangDraf} className="shrink-0 text-base!">
                                Hapus draf
                            </Tombol>
                        </div>
                    )}

                    {Object.keys(form.errors).length > 0 && (
                        <div role="alert" className="rounded-xl bg-darurat-50 p-4 text-base font-semibold text-darurat-900">
                            {form.errors.kirim ?? 'Ada isian yang perlu diperbaiki. Isian lain tidak hilang.'}
                        </div>
                    )}

                    <form onSubmit={kirim} noValidate className="flex flex-col gap-7 rounded-2xl bg-white p-5 sm:p-11">
                        <Langkah nomor={0} langkah={langkah}>
                            <h1 id="judul-langkah-0" tabIndex={-1} className={judulLangkah}>
                                Pengaduan ini tentang apa?
                            </h1>
                            <Pilihan
                                nama="unit_id"
                                label="Unit"
                                pilihan={unit.map((item) => ({ nilai: item.id, label: item.nama }))}
                                nilai={data.unit_id}
                                onChange={(nilai) => isi('unit_id', nilai)}
                                galat={errors.unit_id}
                            />
                            <Pilihan
                                nama="kategori_id"
                                label="Kategori"
                                pilihan={kategori.map((item) => ({ nilai: item.id, label: item.nama, keterangan: contohKategori(item.nama) }))}
                                nilai={data.kategori_id}
                                onChange={(nilai) => isi('kategori_id', nilai)}
                                galat={errors.kategori_id}
                            />
                        </Langkah>

                        <Langkah nomor={1} langkah={langkah}>
                            <h1 id="judul-langkah-1" tabIndex={-1} className={judulLangkah}>
                                Ceritakan apa yang terjadi
                            </h1>
                            <Kolom id="judul" label="Judul singkat" wajib galat={errors.judul}>
                                <input type="text" maxLength={200} placeholder="Contoh: toilet lantai 2 kotor" {...properti('judul')} className={gayaIsian} />
                            </Kolom>
                            <div className="flex flex-col gap-1.5">
                                <Kolom id="kronologi" label="Ceritanya" wajib keterangan="Apa yang terjadi, dan apa yang Anda harapkan dari sekolah." galat={errors.kronologi}>
                                    <textarea rows={6} maxLength={maksKronologi} {...properti('kronologi', true)} className={`${gayaIsian} resize-y leading-normal`} />
                                </Kolom>
                                <span className="self-end text-[15px] text-redup">
                                    {angka.format(data.kronologi.length)} / {angka.format(maksKronologi)} karakter
                                </span>
                            </div>
                            <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] gap-5">
                                <Kolom id="waktu_kejadian" label="Kapan" opsional="bila tahu" galat={errors.waktu_kejadian}>
                                    <input type="datetime-local" {...properti('waktu_kejadian')} className={gayaIsian} />
                                </Kolom>
                                <Kolom id="lokasi" label="Di mana" opsional="bila tahu" galat={errors.lokasi}>
                                    <input type="text" maxLength={200} placeholder="Contoh: depan kelas 3B" {...properti('lokasi')} className={gayaIsian} />
                                </Kolom>
                            </div>
                            <Kolom
                                id="jabatan_pihak_dikeluhkan"
                                label="Jabatan pihak yang dikeluhkan"
                                opsional="boleh kosong"
                                keterangan="Cukup jabatannya, misalnya petugas tata usaha. Tidak perlu menulis nama."
                                galat={errors.jabatan_pihak_dikeluhkan}
                            >
                                <input type="text" maxLength={150} {...properti('jabatan_pihak_dikeluhkan', true)} className={gayaIsian} />
                            </Kolom>
                        </Langkah>

                        <Langkah nomor={2} langkah={langkah}>
                            <div className="flex flex-col gap-2">
                                <h1 id="judul-langkah-2" tabIndex={-1} className={judulLangkah}>
                                    Ada foto atau berkas?
                                </h1>
                                <p className="text-redup">
                                    Boleh dilewati. Data lokasi dan perangkat pada foto dan video dihapus otomatis, kecuali berkas di dalam ZIP.
                                </p>
                            </div>
                            <UnggahLampiran
                                kanal="pengaduan"
                                aturan={aturanLampiran}
                                onChange={(id, berjalan) => {
                                    form.setData('lampiran', id);
                                    setSedangMengunggah(berjalan);
                                }}
                                galat={errors.lampiran}
                            />
                            <TautanDrive
                                tautan={data.tautan}
                                setuju={data.setuju_tautan}
                                maks={maksTautan}
                                berbagi={berbagiDrive}
                                galat={errors}
                                onChange={(tautan, setuju) => form.setData((isian) => ({ ...isian, tautan, setuju_tautan: setuju }))}
                            />
                        </Langkah>

                        <Langkah nomor={3} langkah={langkah}>
                            <div className="flex flex-col gap-2">
                                <h1 id="judul-langkah-3" tabIndex={-1} className={judulLangkah}>
                                    Ke mana kami memberi kabar?
                                </h1>
                                <p className="text-redup">Nama dan kontak Anda disimpan terenkripsi.</p>
                            </div>
                            <Pilihan
                                nama="jenis_pelapor"
                                label="Anda mengadu sebagai"
                                kisi="sempit"
                                pilihan={jenisPelapor.map((item) => ({ nilai: item.value, label: item.label }))}
                                nilai={data.jenis_pelapor}
                                onChange={(nilai) => isi('jenis_pelapor', nilai)}
                                galat={errors.jenis_pelapor}
                            />
                            <Kolom id="nama" label="Nama lengkap" wajib galat={errors.nama}>
                                <input type="text" autoComplete="name" maxLength={150} {...properti('nama')} className={gayaIsian} />
                            </Kolom>

                            {siswa ? (
                                <div className="flex flex-col gap-4 rounded-xl bg-pengaduan-50 p-5">
                                    <Kolom
                                        id="kontak_orang_tua"
                                        label="Nomor HP atau surel orang tua/wali"
                                        wajib
                                        keterangan="Kami menghubungi orang tua/wali tentang pengaduan ini."
                                        galat={errors.kontak_orang_tua}
                                    >
                                        <input type="text" maxLength={150} {...properti('kontak_orang_tua', true)} className={gayaIsian} />
                                    </Kolom>
                                    <Centang
                                        id="persetujuan_orang_tua"
                                        checked={data.persetujuan_orang_tua}
                                        onChange={atur('persetujuan_orang_tua')}
                                        galat={errors.persetujuan_orang_tua}
                                    >
                                        Orang tua/wali sudah mengetahui dan menyetujui pengaduan ini.
                                    </Centang>
                                </div>
                            ) : (
                                <div className="flex flex-col gap-2.5">
                                    <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] gap-5">
                                        <Kolom id="no_hp" label="Nomor HP/WhatsApp" galat={errors.no_hp}>
                                            <input type="tel" autoComplete="tel" {...properti('no_hp')} className={gayaIsian} />
                                        </Kolom>
                                        <Kolom id="email" label="Surel" galat={errors.email}>
                                            <input type="email" autoComplete="email" {...properti('email')} className={gayaIsian} />
                                        </Kolom>
                                    </div>
                                    <p className="text-base text-redup">Isi salah satu. Bila surel diisi, kode lacak juga dikirim ke sana.</p>
                                </div>
                            )}

                            {/* Honeypot: tidak terlihat oleh manusia, biasanya diisi bot. */}
                            <div aria-hidden="true" className="absolute -left-[9999px] h-px w-px overflow-hidden">
                                <label htmlFor="situs_web">Situs web</label>
                                <input type="text" id="situs_web" tabIndex={-1} autoComplete="off" {...properti('situs_web')} />
                            </div>

                            <div className="flex flex-col gap-3 border-t border-garis pt-5">
                                <Centang id="setuju_ketentuan" checked={data.setuju_ketentuan} onChange={atur('setuju_ketentuan')} galat={errors.setuju_ketentuan}>
                                    Saya menyetujui ketentuan penggunaan dan{' '}
                                    <a href="/privasi" target="_blank" rel="noopener" className="font-semibold text-pengaduan-700 underline underline-offset-4">
                                        kebijakan privasi
                                    </a>
                                    .
                                </Centang>
                                <Altcha onChange={(payload) => isi('altcha', payload)} galat={errors.altcha} />
                            </div>
                        </Langkah>

                        <TombolLangkah
                            langkah={langkah}
                            onMundur={() => pindah(langkah - 1)}
                            labelMaju={terakhir ? labelKirim : 'Lanjut'}
                            nonaktif={terakhir && (processing || sedangMengunggah)}
                        />
                    </form>
                </div>

                <Samping unitDipilih={unitDipilih} kategoriDipilih={kategoriDipilih} unit={unit} kategori={kategori} kontakDaruratCadangan={kontakDaruratCadangan} kontakBantuan={kontakBantuan} />
            </div>
        </PublicLayout>
    );
}
