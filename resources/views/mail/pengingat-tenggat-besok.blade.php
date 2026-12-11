{{-- Tanpa isi laporan, nama pelapor, atau nama terlapor (aturan proyek no. 4); laporan WBS hanya nomor panel. --}}
<x-mail::message>
# Tenggat besok

Laporan berikut bertenggat **{{ $tanggal }}**:

@foreach ($butir as $item)
- {{ $item['jenis'] }} {{ $item['rujukan'] }}: [buka di panel]({{ $item['tautan'] }})
@endforeach

Isi laporan hanya dapat dibaca di panel setelah login. Jangan meneruskan surel ini.

Salam,<br>
SIGAP Vidatra, Yayasan Vidatra
</x-mail::message>
