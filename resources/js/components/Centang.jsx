export default function Centang({ id, checked, onChange, galat, warna = 'pengaduan', children }) {
    return (
        <div className="flex flex-col gap-1.5">
            <label htmlFor={id} className="flex min-h-11 cursor-pointer items-start gap-3 py-1">
                <input
                    type="checkbox"
                    id={id}
                    name={id}
                    checked={checked}
                    onChange={onChange}
                    aria-invalid={galat ? true : undefined}
                    aria-describedby={galat ? `${id}-galat` : undefined}
                    className={`mt-0.5 size-[22px] shrink-0 ${warna === 'wbs' ? 'accent-wbs-600' : 'accent-pengaduan-700'}`}
                />
                <span>{children}</span>
            </label>
            {galat && (
                <p id={`${id}-galat`} className="text-base font-semibold text-darurat-700">
                    {galat}
                </p>
            )}
        </div>
    );
}
