<!DOCTYPE html>
<html lang="pl">
<head>
<meta charset="utf-8">
<title>Bilety – CinePremium</title>
<style>
    @page { margin: 16mm 14mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1b1b1f; }
    h1 { font-size: 16pt; margin: 0 0 2mm 0; }
    .order { color: #666; font-size: 9pt; margin-bottom: 6mm; }
    .ticket { border: 0.4mm solid #2b2b30; border-radius: 3mm; margin-bottom: 7mm; page-break-inside: avoid; overflow: hidden; }
    .ticket.invalid { border-color: #b42318; }
    .brand { background: #d92d20; color: #fff; padding: 2.2mm 5mm; font-size: 9pt; font-weight: bold; letter-spacing: 0.6mm; }
    .invalid .brand { background: #7a271a; }
    .warn { background: #fee4e2; color: #b42318; font-weight: bold; text-align: center; padding: 2mm; font-size: 10pt; }
    table.layout { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; }
    td.poster { width: 26mm; padding: 4mm 0 4mm 5mm; }
    td.poster img { width: 24mm; }
    td.info { padding: 4mm 5mm; }
    td.qr { width: 44mm; padding: 4mm 5mm 4mm 0; text-align: center; }
    .title { font-size: 14pt; font-weight: bold; margin: 0 0 2mm 0; }
    .meta { color: #555; font-size: 9pt; margin: 0 0 1.2mm 0; }
    .seat { font-size: 12pt; font-weight: bold; margin: 3mm 0 1mm 0; }
    .code { font-family: 'DejaVu Sans Mono', monospace; font-size: 10pt; letter-spacing: 0.4mm; }
    .qr img { width: {{ \App\Support\QrImage::QR_SIZE_MM }}mm; height: {{ \App\Support\QrImage::QR_SIZE_MM }}mm; }
    .hint { font-size: 7.5pt; color: #777; margin-top: 1.5mm; }
</style>
</head>
<body>
<h1>Bilety – CinePremium</h1>
<p class="order">Zamówienie: {{ $orderNumber }}</p>
@foreach ($tickets as $ticket)
    <div class="ticket {{ $ticket['isActive'] ? '' : 'invalid' }}">
        <div class="brand">CINEPREMIUM</div>
        @if (! $ticket['isActive'])
            <div class="warn">BILET NIEWAŻNY – {{ $ticket['statusLabel'] }}</div>
        @endif
        <table class="layout">
            <tr>
                @if (! empty($ticket['posterImage']))
                    <td class="poster"><img src="{{ $ticket['posterImage'] }}" alt="Plakat: {{ $ticket['movieTitle'] }}"></td>
                @endif
                <td class="info">
                    <p class="title">{{ $ticket['movieTitle'] }}</p>
                    <p class="meta">Czas trwania: {{ $ticket['durationMin'] }} min</p>
                    <p class="meta">Sala: {{ $ticket['hallName'] }}</p>
                    <p class="meta">Seans: {{ $ticket['startsAt'] }} – {{ $ticket['endsAt'] }} (czas lokalny kina)</p>
                    <p class="seat">Rząd {{ $ticket['rowLabel'] }}, miejsce {{ $ticket['seatNumber'] }}, strefa {{ $ticket['zone'] }}</p>
                    <p class="meta">Kod biletu: <span class="code">{{ $ticket['ticketCode'] }}</span></p>
                    @if (empty($ticket['qrImage']))
                        <p class="meta">Kod QR: {{ $ticket['qrContent'] }}</p>
                    @endif
                </td>
                @if (! empty($ticket['qrImage']))
                    <td class="qr">
                        <img src="{{ $ticket['qrImage'] }}" alt="Kod QR biletu {{ $ticket['ticketCode'] }}">
                        <p class="hint">Pokaż ten kod przy wejściu na salę</p>
                    </td>
                @endif
            </tr>
        </table>
    </div>
@endforeach
</body>
</html>
