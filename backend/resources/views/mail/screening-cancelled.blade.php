<p>Dzień dobry {{ $firstName }},</p>
<p>z przykrością informujemy, że seans „{{ $movieTitle }}” zaplanowany na {{ $startsAtLocal }} został odwołany. Dotyczy to Twojego zamówienia <strong>{{ $orderNumber }}</strong>.</p>
@if ($refundOrdered)
<p>Zlecyliśmy automatyczny zwrot pełnej kwoty zamówienia. Wyślemy kolejną wiadomość po potwierdzeniu zwrotu przez operatora płatności.</p>
@else
<p>Zamówienie nie było opłacone, więc zostało anulowane i nie są pobierane żadne opłaty.</p>
@endif
<p>Przepraszamy za utrudnienia.</p>
