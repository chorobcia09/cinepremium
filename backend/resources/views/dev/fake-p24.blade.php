<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Przelewy24 – symulator (tylko środowisko deweloperskie)</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 28rem; margin: 3rem auto; padding: 0 1rem; color: #1a1a2e; }
        .box { border: 1px solid #ccc; border-radius: .5rem; padding: 1.5rem; }
        .warn { background: #fff4d6; border-radius: .25rem; padding: .5rem .75rem; font-size: .85rem; }
        button { font-size: 1rem; padding: .6rem 1rem; border-radius: .35rem; border: 0; cursor: pointer; margin-right: .5rem; }
        .pay { background: #1a7f37; color: #fff; } .cancel { background: #e5e5e5; }
    </style>
</head>
<body>
<div class="box">
    <p class="warn">Symulator bramki płatności. W produkcji klient zobaczy stronę Przelewy24.</p>
    <h1>Płatność za zamówienie</h1>
    <p>Numer zamówienia: <strong>{{ $payment->order->order_number }}</strong></p>
    <p>Kwota: <strong>{{ $amount }} PLN</strong></p>
    <form method="post" action="{{ $action }}">
        <button class="pay" type="submit" name="action" value="pay">Zapłać (symulacja BLIK)</button>
        <button class="cancel" type="submit" name="action" value="cancel">Rezygnuję</button>
    </form>
</div>
</body>
</html>
