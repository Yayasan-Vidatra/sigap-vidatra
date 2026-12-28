import { tautanTelepon } from '../lib/kontak';

/**
 * Nomor darurat dari Pengaturan sebagai tautan telepon; isian yang bukan nomor tampil sebagai teks.
 */
export function NomorDarurat({ kontak, className = '' }) {
    const tel = tautanTelepon(kontak);

    return tel ? (
        <a href={tel} className={`inline-flex min-h-11 items-center font-bold break-words underline underline-offset-4 ${className}`}>
            {kontak}
        </a>
    ) : (
        <strong className={`break-words ${className}`}>{kontak}</strong>
    );
}

function hurufKecil(kalimat) {
    return kalimat.charAt(0).toLowerCase() + kalimat.slice(1);
}

/*
 * Kontak darurat dari Pengaturan; unit yang belum punya kontak mendapat kalimat cadangan dari server
 * (Unit::KONTAK_DARURAT_CADANGAN), bukan ajakan menghubungi nomor yang tidak tampil.
 */
export default function KontakDarurat({ kontakDarurat, jumlahUnit, kontakDaruratCadangan }) {
    return (
        <>
            {kontakDarurat.length > 0 && (
                <ul className="grid grid-cols-[repeat(auto-fit,minmax(130px,1fr))] gap-x-6 gap-y-1">
                    {kontakDarurat.map((item) => (
                        <li key={item.unit}>
                            <span className="block text-[15px]">{item.unit}</span>
                            <NomorDarurat kontak={item.kontak} />
                        </li>
                    ))}
                </ul>
            )}
            {kontakDarurat.length < jumlahUnit && (
                <p className="font-semibold">{kontakDarurat.length > 0 ? `Unit lain: ${hurufKecil(kontakDaruratCadangan)}` : kontakDaruratCadangan}</p>
            )}
        </>
    );
}
