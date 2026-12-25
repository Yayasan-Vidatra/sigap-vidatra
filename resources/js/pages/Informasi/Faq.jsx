import { Head, Link } from '@inertiajs/react';
import TeksBerparagraf from '../../components/TeksBerparagraf';
import PublicLayout, { judulHalaman } from '../../layouts/PublicLayout';

export default function Faq({ pertanyaan, targetPengaduan }) {
    return (
        <PublicLayout lebar="sedang">
            <Head title="Tanya Jawab (FAQ)" />

            <div className="flex flex-col gap-6">
                <header className="flex flex-col gap-2">
                    <h1 className={judulHalaman}>Tanya jawab</h1>
                    <p className="text-redup">Jawaban singkat tentang cara mengadu, melacak pengaduan, dan kerahasiaan.</p>
                </header>

                {pertanyaan.length === 0 ? (
                    <p className="rounded-2xl border border-garis bg-white p-5 sm:p-7 text-redup">
                        Tanya jawab sedang disiapkan.
                    </p>
                ) : (
                    <section className="flex flex-col gap-3">
                        {pertanyaan.map((butir, i) => (
                            <details key={i} className="group rounded-2xl border border-garis bg-white px-5 py-3 sm:px-7" open={i === 0}>
                                <summary className="flex min-h-11 cursor-pointer list-none items-center text-lg font-bold marker:hidden">
                                    <span className="flex items-start justify-between gap-3">
                                        {butir.pertanyaan}
                                        <span aria-hidden="true" className="text-redup group-open:rotate-45">
                                            +
                                        </span>
                                    </span>
                                </summary>
                                <div className="mt-3">
                                    <TeksBerparagraf teks={butir.jawaban} />
                                </div>
                            </details>
                        ))}
                    </section>
                )}

                <section className="flex flex-col gap-3 rounded-2xl border border-garis bg-white p-5 sm:p-7">
                    <h2 className="font-judul text-[22px] leading-tight font-bold">Target waktu penanganan</h2>
                    <p className="text-redup">Dihitung dalam hari kerja (Senin sampai Jumat).</p>

                    {targetPengaduan.length === 0 ? (
                        <p className="text-redup">Belum ada kategori pengaduan.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-redup">
                                    <tr>
                                        <th className="py-2 pr-3 font-medium">Kategori</th>
                                        <th className="py-2 pr-3 font-medium">Tanggapan awal</th>
                                        <th className="py-2 font-medium">Selesai</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {targetPengaduan.map((baris) => (
                                        <tr key={baris.kategori}>
                                            <td className="py-2 pr-3">{baris.kategori}</td>
                                            <td className="py-2 pr-3">{baris.tanggapan} hari kerja</td>
                                            <td className="py-2">{baris.selesai} hari kerja</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <p className="text-base text-redup">
                    Baca juga{' '}
                    <Link href="/privasi" className="font-medium text-pengaduan-700 underline underline-offset-4">
                        Kebijakan Privasi
                    </Link>
                    .
                </p>
            </div>
        </PublicLayout>
    );
}
