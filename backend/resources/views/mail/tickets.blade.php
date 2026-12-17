<p>Dzień dobry {{ $firstName }},</p>
<p>dziękujemy za zakup! W załączniku znajdziesz bilety w formacie PDF. Pokaż kod QR z pliku lub z ekranu telefonu przy wejściu na salę.</p>
<ul>
    <li>Film: <strong>{{ $movieTitle }}</strong></li>
    <li>Data i godzina seansu: <strong>{{ $startsAtLocal }}</strong></li>
    <li>Sala: <strong>{{ $hallName }}</strong></li>
    <li>Miejsca:
        @foreach ($seats as $seat)
            rząd {{ $seat['rowLabel'] }}, miejsce {{ $seat['seatNumber'] }} ({{ $seat['zone'] }})@if (! $loop->last); @endif
        @endforeach
    </li>
    <li>Numer zamówienia: <strong>{{ $orderNumber }}</strong></li>
</ul>
<p>Bilety są też dostępne w zakładce „Moje bilety” na stronie kina.</p>
