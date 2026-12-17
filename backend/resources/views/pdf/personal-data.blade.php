<!DOCTYPE html>
<html lang="pl">
<head><meta charset="utf-8"><title>Kopia danych osobowych – CinePremium</title></head>
<body>
<h1>Kopia danych osobowych – CinePremium</h1>
<p>Wygenerowano: {{ $data['generatedAt'] }} (UTC)</p>

<h2>Dane konta</h2>
<p>Imię: {{ $data['user']['firstName'] }}</p>
<p>Nazwisko: {{ $data['user']['lastName'] }}</p>
<p>E-mail: {{ $data['user']['email'] }}</p>
<p>Rola: {{ $data['user']['role'] }}</p>
<p>Zgoda na Regulamin i Politykę Prywatności: {{ $data['user']['gdprConsentAt'] ?? '–' }}</p>
<p>Potwierdzenie adresu e-mail: {{ $data['user']['emailVerifiedAt'] ?? '–' }}</p>

<h2>Historia zamówień ({{ count($data['orders']) }})</h2>
@forelse ($data['orders'] as $order)
    <div>
        <p>Zamówienie {{ $order['orderNumber'] }} – {{ $order['status'] }} – {{ $order['amountPln'] }} PLN</p>
        <p>{{ $order['movieTitle'] }}, {{ $order['hallName'] }}, seans {{ $order['startsAt'] }} (UTC), złożone {{ $order['createdAt'] }} (UTC)</p>
        @foreach ($order['seats'] as $seat)
            <p>Rząd {{ $seat['rowLabel'] }}, miejsce {{ $seat['seatNumber'] }}, {{ $seat['zone'] }}, {{ $seat['unitPricePln'] }} PLN</p>
        @endforeach
        @foreach ($order['refunds'] as $refund)
            <p>Zwrot: {{ $refund['status'] }} ({{ $refund['reason'] }})</p>
        @endforeach
    </div>
@empty
    <p>Brak zamówień.</p>
@endforelse
</body>
</html>
