<x-filament-panels::page>
    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    @if ($rekap === null)
        <x-filament::section>
            <p class="text-sm text-gray-700 dark:text-gray-200">Periode tidak sah. Periksa tanggal awal dan akhir.</p>
        </x-filament::section>
    @else
        <x-filament::section description="Periode {{ $rekap['periode'] }}. {{ $rekap['unit'] }}.">
            <div class="sigap-laporan sigap-gulir-tabel">
                @include('laporan.isi', ['rekap' => $rekap, 'minimal' => $minimal])
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
