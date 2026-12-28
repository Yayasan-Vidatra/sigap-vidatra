import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Altcha from '../../components/Altcha';
import PublicLayout, { Kolom, Tombol, gayaIsian, judulHalaman } from '../../layouts/PublicLayout';

/*
 * H-06 Lacak Laporan untuk pengaduan. Kode tidak ada dan kode salah mendapat pesan yang sama dari server. Setelah 5
 * kali gagal, server meminta CAPTCHA dan jeda.
 */
export default function Masuk({ perluCaptcha, sisaJeda, pesan }) {
    const { data, setData, post, processing, errors } = useForm({ kode: '', altcha: '' });
    const [jeda, setJeda] = useState(sisaJeda);

    useEffect(() => setJeda(sisaJeda), [sisaJeda]);

    useEffect(() => {
        if (jeda <= 0) {
            return undefined;
        }

        const pewaktu = window.setTimeout(() => setJeda((detik) => Math.max(0, detik - 1)), 1000);

        return () => window.clearTimeout(pewaktu);
    }, [jeda]);

    function kirim(e) {
        e.preventDefault();
        post('/lacak', { preserveScroll: true });
    }

    return (
        <PublicLayout lebar="sempit">
            <Head title="Lacak Laporan" />

            <h1 className={judulHalaman}>Lacak pengaduan Anda</h1>
            <p className="mt-2 text-redup">Masukkan kode lacak dari Bukti Lapor untuk melihat status dan membalas pesan petugas.</p>

            <form onSubmit={kirim} noValidate className="mt-6 flex flex-col gap-5 rounded-2xl border border-garis bg-white p-5 sm:p-8">
                {pesan && (
                    <p role="status" className="rounded-[10px] bg-amber-50 px-4 py-3 text-base text-amber-950">
                        {pesan}
                    </p>
                )}

                <Kolom id="kode" label="Kode lacak" galat={errors.kode}>
                    <input
                        id="kode"
                        name="kode"
                        type="text"
                        autoComplete="off"
                        autoCapitalize="characters"
                        spellCheck={false}
                        placeholder="PGD-2612-XXXXXX"
                        value={data.kode}
                        onChange={(e) => setData('kode', e.target.value)}
                        aria-invalid={errors.kode ? true : undefined}
                        aria-describedby={errors.kode ? 'kode-galat' : undefined}
                        className={`${gayaIsian} uppercase`}
                    />
                </Kolom>

                {perluCaptcha && (
                    <div className="flex flex-col gap-2">
                        <p className="text-base text-redup">Terlalu banyak percobaan. Selesaikan verifikasi berikut.</p>
                        <Altcha onChange={(payload) => setData('altcha', payload)} galat={errors.altcha} />
                    </div>
                )}

                <Tombol type="submit" disabled={processing || jeda > 0} className="min-h-14">
                    {jeda > 0 ? `Coba lagi dalam ${jeda} detik` : processing ? 'Memeriksa…' : 'Lacak'}
                </Tombol>

                <p className="text-base text-redup">
                    Belum punya kode lacak?{' '}
                    <Link href="/pengaduan" className="font-semibold text-pengaduan-700 underline underline-offset-4">
                        Buat pengaduan
                    </Link>
                </p>
            </form>
        </PublicLayout>
    );
}
