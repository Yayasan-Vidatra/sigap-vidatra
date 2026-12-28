import { Head, Link } from '@inertiajs/react';
import KartuKode from '../components/KartuKode';
import PublicLayout, { Tombol, judulHalaman } from '../layouts/PublicLayout';

/** H-05 Bukti Lapor pengaduan (US-07). Kode lacak dibawa lewat sesi, dan halaman ini hanya tampil sekali. */
export default function BuktiLapor({ kodeLacak, judul, unit = null, target = null, lampiran = [], masaUnduhPdfMenit }) {
    return (
        <PublicLayout formulir>
            <Head title="Bukti Lapor" />
            <section className="mx-auto flex max-w-[720px] flex-col gap-6 rounded-2xl bg-white p-6 sm:p-12">
                <div className="flex flex-col gap-2.5">
                    <h1 className={judulHalaman}>Terima kasih, pengaduan Anda sudah kami terima</h1>
                    {judul && <p className="text-redup">“{judul}”</p>}
                    <p className="text-redup">Simpan kode ini. Anda memerlukannya untuk melihat perkembangan dan membalas pesan petugas. Halaman ini hanya tampil sekali.</p>
                </div>

                <KartuKode kode={kodeLacak}>
                    {/* Unduhan biasa (bukan kunjungan Inertia); kode lacak diambil server dari sesi, bukan dari URL. */}
                    <Tombol href="/selesai/pdf" biasa varian="utama" className="min-h-14! flex-[1_1_200px]">
                        Unduh Bukti Lapor (PDF)
                    </Tombol>
                </KartuKode>
                <p className="-mt-3 text-base text-redup">PDF bisa diunduh selama {masaUnduhPdfMenit} menit setelah pengaduan dikirim.</p>

                <div>
                    <h2 className="mb-2 text-[19px] font-bold">Berikutnya</h2>
                    <ol className="flex list-decimal flex-col gap-2 pl-5.5 text-redup">
                        <li>{target ? `Admin memeriksa pengaduan dalam ${target.tanggapan} hari kerja.` : 'Admin memeriksa pengaduan Anda.'}</li>
                        <li>
                            {unit ?? 'Unit sekolah'} menangani{target ? `, paling lama ${target.selesai} hari kerja` : ''}.
                        </li>
                        <li>
                            Anda diminta menerima atau menolak hasilnya di halaman{' '}
                            <Link href="/lacak" className="font-semibold text-pengaduan-700 underline underline-offset-4">
                                Lacak
                            </Link>
                            .
                        </li>
                    </ol>
                </div>

                {lampiran.length > 0 && (
                    <div>
                        <h2 className="mb-2 text-[19px] font-bold">Lampiran terkirim</h2>
                        <ul className="flex list-disc flex-col gap-1 pl-5.5 break-words text-redup">
                            {lampiran.map((nama) => (
                                <li key={nama}>{nama}</li>
                            ))}
                        </ul>
                        <p className="mt-2 text-base text-redup">
                            Lampiran sedang diperiksa keamanannya. Bila ada berkas yang tidak dapat diterima, Anda diberi tahu di halaman Lacak.
                        </p>
                    </div>
                )}

                <Link href="/pengaduan" className="inline-flex min-h-11 items-center self-start font-bold text-pengaduan-700 underline underline-offset-4">
                    Buat pengaduan lain
                </Link>
            </section>
        </PublicLayout>
    );
}
