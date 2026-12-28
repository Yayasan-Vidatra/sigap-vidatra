/*
 * Pilihan tunggal berbentuk kartu (radio), dipakai formulir publik. pilihan: daftar { nilai, label, keterangan }.
 * kolom: lebar minimal satu kartu sebelum turun baris, atau 'satu' untuk satu kolom.
 */
const KISI = {
    satu: 'grid-cols-1',
    sempit: 'grid-cols-[repeat(auto-fit,minmax(140px,1fr))]',
    lebar: 'grid-cols-[repeat(auto-fit,minmax(min(100%,230px),1fr))]',
};

const WARNA = {
    pengaduan: { dipilih: 'border-pengaduan-700 bg-pengaduan-100 ring-1 ring-pengaduan-700', radio: 'accent-pengaduan-700' },
    wbs: { dipilih: 'border-wbs-600 bg-wbs-100 ring-1 ring-wbs-600', radio: 'accent-wbs-600' },
};

export default function Pilihan({ nama, label, keterangan, pilihan, nilai, onChange, galat, kisi = 'lebar', warna = 'pengaduan' }) {
    const dijelaskan = [galat ? `${nama}-galat` : null, keterangan ? `${nama}-keterangan` : null].filter(Boolean).join(' ');

    return (
        <div className="flex min-w-0 flex-col gap-3">
            <div>
                <span id={`${nama}-label`} className="font-bold">
                    {label}
                </span>
                {keterangan && (
                    <p id={`${nama}-keterangan`} className="mt-1 text-base text-redup">
                        {keterangan}
                    </p>
                )}
            </div>
            <div
                role="radiogroup"
                aria-labelledby={`${nama}-label`}
                aria-describedby={dijelaskan || undefined}
                aria-invalid={galat ? true : undefined}
                aria-required="true"
                className={`grid gap-2.5 ${KISI[kisi]}`}
            >
                {pilihan.map((item) => {
                    const dipilih = String(nilai) === String(item.nilai);

                    return (
                        <label
                            key={item.nilai}
                            className={`flex min-h-14 cursor-pointer gap-3 rounded-[10px] border-[1.5px] px-3.5 py-3 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-tinta ${item.keterangan ? 'items-start' : 'items-center'} ${
                                dipilih ? WARNA[warna].dipilih : galat ? 'border-darurat-700 bg-white' : 'border-[#a9b4cb] bg-white hover:bg-slate-50'
                            }`}
                        >
                            <input
                                type="radio"
                                name={nama}
                                value={item.nilai}
                                checked={dipilih}
                                onChange={() => onChange(item.nilai)}
                                className={`m-0 size-5 shrink-0 outline-none ${item.keterangan ? 'mt-0.5' : ''} ${WARNA[warna].radio}`}
                            />
                            <span className="min-w-0 leading-snug">
                                <span className="block font-semibold">{item.label}</span>
                                {item.keterangan && <span className="mt-0.5 block text-[15px] text-redup">{item.keterangan}</span>}
                            </span>
                        </label>
                    );
                })}
            </div>
            {galat && (
                <p id={`${nama}-galat`} className="text-base font-semibold text-darurat-700">
                    {galat}
                </p>
            )}
        </div>
    );
}
