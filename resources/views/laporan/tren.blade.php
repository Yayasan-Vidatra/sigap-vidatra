{{-- Tren bulanan sebagai grafik batang tegak tanpa skrip (layar dan dompdf): batang biru = masuk, batang muda = selesai. --}}
@php($terbesar = max(1, ...array_map(fn (array $item): int => max($item['masuk'], $item['selesai']), $tren ?: [['masuk' => 0, 'selesai' => 0]])))
@php($tinggi = 90)
<table class="sigap-tren" aria-label="Grafik pengaduan masuk dan selesai per bulan">
    <tr>
        @foreach ($tren as $item)
            <td class="sigap-tren-kolom">
                <table class="sigap-tren-pasangan" role="presentation">
                    <tr>
                        <td class="sigap-tren-nilai">{{ $item['masuk'] }}</td>
                        <td class="sigap-tren-nilai">{{ $item['selesai'] }}</td>
                    </tr>
                    <tr>
                        @foreach (['masuk', 'selesai'] as $jenis)
                            <td class="sigap-tren-sel" style="height: {{ $tinggi }}px">
                                @if ($item[$jenis] > 0)
                                    <div class="sigap-tren-batang sigap-tren-{{ $jenis }}" style="height: {{ max(2, round($item[$jenis] / $terbesar * $tinggi)) }}px">&nbsp;</div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                </table>
                <div class="sigap-tren-bulan">{{ $item['bulan'] }}</div>
            </td>
        @endforeach
    </tr>
</table>
<p class="sigap-tren-legenda"><span class="sigap-tren-kunci sigap-tren-masuk">&nbsp;</span> Masuk <span class="sigap-tren-kunci sigap-tren-selesai">&nbsp;</span> Selesai</p>
