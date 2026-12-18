<!DOCTYPE html>
<html lang="pl">
<head>
<meta charset="utf-8">
<title>Kopia danych osobowych – CinePremium</title>
<style>
    @page { margin: 16mm 14mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1b1b1f; }
    h1 { font-size: 16pt; margin: 0 0 3mm 0; }
    h2 { font-size: 12pt; margin: 7mm 0 2mm 0; border-bottom: 0.3mm solid #999; padding-bottom: 1mm; }
    p { margin: 0 0 1.4mm 0; }
    div { margin-bottom: 3mm; }
</style>
</head>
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
