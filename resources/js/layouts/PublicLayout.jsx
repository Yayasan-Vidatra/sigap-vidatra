import { Link } from '@inertiajs/react';

/*
 * Tata letak dan komponen bersama halaman publik H-01 sampai H-08 (redesign 25-12, prd/log-deviasi.md). Pengaduan
 * memakai biru lembut dengan header putih; WBS memakai biru tua. Semua aset (logo, huruf) dari situs
 * sendiri; tidak ada domain lain, sehingga aman dipakai di halaman /wbs*.
 */

const LEBAR = {
    penuh: 'max-w-[1248px]',
    formulir: 'max-w-[1128px]',
    sedang: 'max-w-[768px]',
    sempit: 'max-w-lg',
};

export const wadah = 'mx-auto w-full max-w-[1248px] px-5 sm:px-6';
export const wadahWbs = 'mx-auto w-full max-w-[1168px] px-5 sm:px-6';

export const judulBesar = 'font-judul text-[38px] leading-[1.03] font-extrabold tracking-[-0.02em] text-balance sm:text-[50px] lg:text-[62px]';
export const judulBagian = 'font-judul text-[30px] leading-[1.08] font-bold tracking-[-0.015em] text-balance lg:text-[42px]';
export const judulHalaman = 'font-judul text-[30px] leading-[1.1] font-bold tracking-[-0.015em] text-balance sm:text-[38px]';
export const judulLangkah = 'font-judul text-[28px] leading-[1.1] font-bold tracking-[-0.015em] text-balance outline-none sm:text-[36px]';

export const gayaIsian =
    'w-full min-h-[54px] rounded-[10px] border-[1.5px] border-tepi bg-white px-4 py-3 text-[17px] text-tinta placeholder:text-slate-500 focus:border-pengaduan-700 focus:outline-none focus:ring-2 focus:ring-pengaduan-700/25 aria-invalid:border-darurat-700';

const VARIAN_TOMBOL = {
    utama: 'bg-pengaduan-700 text-white hover:bg-pengaduan-800 focus-visible:outline-pengaduan-700',
    wbs: 'bg-wbs-700 text-white hover:bg-wbs-600 focus-visible:outline-wbs-700',
    wbsBiru: 'bg-wbs-600 text-white hover:bg-wbs-700 focus-visible:outline-wbs-700',
    garis: 'border-[1.5px] border-tepi bg-white text-tinta hover:bg-slate-50 focus-visible:outline-pengaduan-700',
    garisWbs: 'border-[1.5px] border-wbs-700 bg-white text-wbs-700 hover:bg-wbs-50 focus-visible:outline-wbs-700',
    garisPutih: 'border-2 border-white bg-transparent text-white hover:bg-white/10 focus-visible:outline-white',
    kaca: 'border border-white/60 bg-white/88 text-tinta hover:bg-white focus-visible:outline-white',
    putih: 'bg-white text-wbs-700 hover:bg-wbs-100 focus-visible:outline-white',
    bahaya: 'bg-darurat-700 text-white hover:bg-darurat-900 focus-visible:outline-darurat-700',
};

/**
 * Tombol atau tautan bergaya tombol, tinggi minimal 52 px. href internal memakai Link Inertia; unduhan dan
 * tautan biasa memakai biasa=true.
 */
export function Tombol({ href, biasa = false, varian = 'utama', className = '', children, ...sisa }) {
    const kelas = `inline-flex min-h-[52px] cursor-pointer items-center justify-center gap-2 rounded-[10px] px-5 py-3 text-center text-[17px] font-bold transition-colors focus-visible:outline-3 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-60 ${VARIAN_TOMBOL[varian]} ${className}`;

    if (href) {
        return biasa ? (
            <a href={href} className={kelas} {...sisa}>
                {children}
            </a>
        ) : (
            <Link href={href} className={kelas} {...sisa}>
                {children}
            </Link>
        );
    }

    return (
        <button type="button" className={kelas} {...sisa}>
            {children}
        </button>
    );
}

export function Kartu({ as: Komponen = 'section', className = '', children, ...sisa }) {
    return (
        <Komponen className={`rounded-2xl border border-garis bg-white p-5 sm:p-7 ${className}`} {...sisa}>
            {children}
        </Komponen>
    );
}

export function Kolom({ id, label, wajib = false, opsional, keterangan, galat, children }) {
    return (
        <div className="flex min-w-0 flex-col gap-2">
            <label htmlFor={id} className="text-[17px] font-bold text-tinta">
                {label}
                {wajib && <span className="sr-only"> (wajib)</span>}
                {opsional && <span className="font-normal text-redup"> ({opsional})</span>}
            </label>
            {keterangan && (
                <p id={`${id}-keterangan`} className="-mt-1 text-base text-redup">
                    {keterangan}
                </p>
            )}
            {children}
            {galat && (
                <p id={`${id}-galat`} className="text-base font-semibold text-darurat-700">
                    {galat}
                </p>
            )}
        </div>
    );
}

export function Panah({ ukuran = 20, className = '' }) {
    return (
        <svg
            aria-hidden="true"
            width={ukuran}
            height={ukuran}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2.3"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={`shrink-0 ${className}`}
        >
            <path d="M5 12h14M13 6l6 6-6 6" />
        </svg>
    );
}

export function Logo({ ukuran = 44, putih = false }) {
    return (
        <img
            src="/img/logo-96.png"
            srcSet="/img/logo-96.png 1x, /img/logo-192.png 2x"
            alt=""
            width={ukuran}
            height={ukuran}
            className={`shrink-0 object-contain ${putih ? 'rounded-full bg-white p-0.5' : ''}`}
            style={{ width: ukuran, height: ukuran }}
        />
    );
}

const tautanTerang = 'inline-flex min-h-11 items-center text-base font-semibold hover:underline hover:underline-offset-4';

function Merek({ href, nama, keterangan, putih = false }) {
    return (
        <Link href={href} className={`flex min-h-12 min-w-0 items-center gap-3 ${putih ? 'text-white' : 'text-tinta'}`}>
            <Logo ukuran={42} putih={putih} />
            <span className="flex min-w-0 flex-col leading-tight">
                <span className="font-judul text-[19px] font-bold">{nama}</span>
                {keterangan && <span className={`text-sm ${putih ? 'text-wbs-200' : 'text-redup'}`}>{keterangan}</span>}
            </span>
        </Link>
    );
}

/** Header Pengaduan: nama situs dan menu; di HP menu turun ke baris kedua. */
function Header({ beranda }) {
    return (
        <header className="bg-white">
            <div className={`${wadah} flex flex-wrap items-center justify-between gap-x-7 gap-y-1 py-3`}>
                <Merek href="/" nama="SIGAP Vidatra" keterangan="Yayasan Vidatra Bontang" />
                <nav aria-label="Menu utama" className="flex flex-wrap items-center gap-x-4 sm:gap-x-6">
                    {beranda ? (
                        <a href="#cara" className={tautanTerang}>
                            Cara kerja
                        </a>
                    ) : (
                        <Link href="/pengaduan" className={tautanTerang}>
                            Buat pengaduan
                        </Link>
                    )}
                    <Link href="/faq" className={tautanTerang}>
                        Tanya jawab
                    </Link>
                    <Link href="/lacak" className={`${tautanTerang} text-pengaduan-700`}>
                        {beranda ? 'Lacak pengaduan' : 'Lacak'}
                    </Link>
                </nav>
            </div>
        </header>
    );
}

export function HeaderWbs({ beranda = false }) {
    return (
        <header className="bg-wbs-700 text-white">
            <div className={`${wadahWbs} flex flex-wrap items-center justify-between gap-x-7 gap-y-1 py-3.5`}>
                <Merek href="/wbs" nama="Pelaporan Pelanggaran" keterangan="Yayasan Vidatra, khusus internal" putih />
                <nav aria-label="Menu utama">
                    {beranda ? (
                        <a href="#lacak" className={`${tautanTerang} underline underline-offset-4`}>
                            Lacak laporan
                        </a>
                    ) : (
                        <Link href="/wbs" className={`${tautanTerang} underline underline-offset-4`}>
                            Buat laporan
                        </Link>
                    )}
                </nav>
            </div>
        </header>
    );
}

/** Header ringkas saat mengisi formulir: nama situs dan Keluar saja. */
function HeaderFormulir({ wbs, onKeluar }) {
    const kelas = 'inline-flex min-h-11 cursor-pointer items-center text-base font-semibold underline underline-offset-4';

    return (
        <header className={wbs ? 'bg-wbs-700 text-white' : 'border-b border-garis bg-white text-tinta'}>
            <div className={`mx-auto flex items-center justify-between gap-4 px-5 py-2.5 sm:px-6 ${LEBAR.formulir}`}>
                <span className="flex min-h-12 min-w-0 items-center gap-3">
                    <Logo ukuran={40} putih={wbs} />
                    <span className="font-judul text-[19px] leading-tight font-bold">{wbs ? 'Pelaporan Pelanggaran' : 'SIGAP Vidatra'}</span>
                </span>
                {onKeluar ? (
                    <button type="button" onClick={onKeluar} className={kelas}>
                        Keluar
                    </button>
                ) : (
                    <Link href={wbs ? '/wbs' : '/'} className={kelas}>
                        Keluar
                    </Link>
                )}
            </div>
        </header>
    );
}

function Footer() {
    return (
        <footer className="bg-pengaduan-900 text-pengaduan-200">
            <div className={`${wadah} flex flex-wrap items-center justify-between gap-x-10 gap-y-7 py-12`}>
                <div className="flex items-center gap-3.5">
                    <Logo ukuran={48} putih />
                    <div className="text-base leading-normal">
                        <div className="text-lg font-bold text-white">SIGAP Vidatra</div>
                        SD, SMP, SMA YPVDP dan Pelaksana Harian
                    </div>
                </div>
                <nav aria-label="Tautan bawah" className="flex flex-wrap items-center gap-x-7 gap-y-1 font-semibold text-white">
                    <Link href="/lacak" className="inline-flex min-h-11 items-center underline underline-offset-4">
                        Lacak pengaduan
                    </Link>
                    <Link href="/faq" className="inline-flex min-h-11 items-center underline underline-offset-4">
                        Tanya jawab
                    </Link>
                    <Link href="/privasi" className="inline-flex min-h-11 items-center underline underline-offset-4">
                        Kebijakan privasi
                    </Link>
                </nav>
            </div>
        </footer>
    );
}

function LewatiKeIsi() {
    return (
        <a
            href="#isi"
            className="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-3 focus:font-semibold focus:text-tinta"
        >
            Lewati ke isi
        </a>
    );
}

/**
 * Kerangka halaman publik.
 *
 * - polos: halaman mengatur sendiri lebar dan latar setiap bagian (Beranda dan halaman utama WBS).
 * - formulir: header ringkas dengan Keluar, tanpa menu dan footer, agar pengisian tidak terganggu. onKeluar mengganti
 *   tautan Keluar bila halaman perlu bertanya dulu.
 * - lebar: penuh, sedang, atau sempit. wbs: warna dan menu kanal WBS internal.
 */
export default function PublicLayout({ children, polos = false, formulir = false, lebar = 'penuh', wbs = false, onKeluar }) {
    const latar = formulir ? (wbs ? 'bg-[#e9edf5]' : 'bg-pengaduan-50') : polos && !wbs ? 'bg-white' : wbs ? 'bg-wbs-50' : 'bg-latar';
    const isi = formulir
        ? `mx-auto w-full flex-1 px-5 pt-6 pb-16 sm:px-6 sm:pt-10 ${LEBAR.formulir}`
        : `mx-auto w-full flex-1 px-5 pt-8 pb-16 sm:px-6 sm:pt-12 ${wbs && lebar === 'penuh' ? 'max-w-[1168px]' : (LEBAR[lebar] ?? LEBAR.penuh)}`;

    return (
        <div className={`flex min-h-screen flex-col overflow-x-clip font-sans text-[17px] leading-[1.55] text-tinta ${latar}`}>
            <LewatiKeIsi />
            {formulir ? <HeaderFormulir wbs={wbs} onKeluar={onKeluar} /> : wbs ? <HeaderWbs beranda={polos} /> : <Header beranda={polos} />}
            <main id="isi" className={polos ? 'flex-1' : isi}>
                {children}
            </main>
            {!formulir && !wbs && <Footer />}
        </div>
    );
}
