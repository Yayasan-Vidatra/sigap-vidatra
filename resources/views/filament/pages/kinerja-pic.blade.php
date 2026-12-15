<x-filament-panels::page>
    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    <x-filament::section description="Pengaduan yang masuk pada periode {{ $periode ?? '-' }}, dikelompokkan menurut PIC disposisi terakhir. Lama penanganan dalam hari kerja, tanpa masa jeda.">
        @if ($baris === null)
            <p class="text-sm text-gray-700 dark:text-gray-200">Periode tidak sah. Periksa tanggal awal dan akhir.</p>
        @else
            <div class="sigap-gulir-tabel">
                <table class="sigap-tabel-rekap">
                    <thead>
                        <tr>
                            <th scope="col">PIC</th>
                            <th scope="col">Unit</th>
                            <th scope="col" class="sigap-angka">Ditangani</th>
                            <th scope="col" class="sigap-angka">Tepat waktu</th>
                            <th scope="col" class="sigap-angka">Rata-rata lama penanganan</th>
                            <th scope="col" class="sigap-angka">Nilai kepuasan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($baris as $item)
                            <tr>
                                <td>{{ $item['pic'] }}</td>
                                <td>{{ $item['unit'] }}</td>
                                <td class="sigap-angka">{{ $item['ditangani'] }}</td>
                                <td class="sigap-angka">{{ \App\Services\Rekap\RekapLaporan::persen($item['tepat_persen']) }}</td>
                                <td class="sigap-angka">{{ $angka($item['rata_rata_hari']) }} hari kerja</td>
                                <td class="sigap-angka">{{ $angka($item['kepuasan']) }} ({{ $item['jumlah_nilai'] }})</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="sigap-kosong">Belum ada pengaduan yang didisposisikan pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
