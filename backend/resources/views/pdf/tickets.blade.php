<!DOCTYPE html>
<html lang="pl">
<head><meta charset="utf-8"><title>Bilety – CinePremium</title></head>
<body>
<h1>Bilety – CinePremium</h1>
<p>Zamówienie: {{ $orderNumber }}</p>
@foreach ($tickets as $ticket)
    <div>
        <h2>{{ $ticket['movieTitle'] }}</h2>
        @if (! $ticket['isActive'])
            <p>BILET NIEWAŻNY – {{ $ticket['statusLabel'] }}</p>
        @endif
        @if ($ticket['posterUrl'])
            <img src="{{ $ticket['posterUrl'] }}" alt="Plakat: {{ $ticket['movieTitle'] }}" height="120">
        @endif
        <p>Czas trwania: {{ $ticket['durationMin'] }} min</p>
        <p>Sala: {{ $ticket['hallName'] }}</p>
        <p>Seans: {{ $ticket['startsAt'] }} – {{ $ticket['endsAt'] }} (czas lokalny kina)</p>
        <p>Rząd {{ $ticket['rowLabel'] }}, miejsce {{ $ticket['seatNumber'] }}, strefa {{ $ticket['zone'] }}</p>
        <p>Kod biletu: {{ $ticket['ticketCode'] }}</p>
        <p>Kod QR: {{ $ticket['qrContent'] }}</p>
    </div>
@endforeach
</body>
</html>
