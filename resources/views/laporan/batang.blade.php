{{-- Grafik batang sederhana tanpa skrip, untuk layar dan PDF. Nilai null adalah angka WBS < 3: tanpa batang dan tidak ikut skala. --}}
@php($terbesar = max(1, ...array_map(fn (array $item): int => (int) ($item['nilai'] ?? 0), $baris ?: [['nilai' => 0]])))
<table class="sigap-grafik" role="presentation">
    @foreach ($baris as $item)
        <tr>
            <td class="sigap-grafik-label">{{ $item['label'] }}</td>
            <td class="sigap-grafik-batang">
                @if ($item['nilai'] !== null && $item['nilai'] > 0)
                    <div class="sigap-grafik-isi" style="width: {{ round($item['nilai'] / $terbesar * 100) }}%">&nbsp;</div>
                @endif
            </td>
            <td class="sigap-angka sigap-grafik-nilai">{{ \App\Services\Rekap\RekapLaporan::teksWbs($item['nilai']) }}</td>
        </tr>
    @endforeach
</table>
