# DOKUMENTACJA TECHNICZNA API – CINEPREMIUM

Wszystkie zapytania do API powinny zawierać nagłówek: `Accept: application/json`

---

## 1. Filmy (Trasy Publiczne)

### **Pobierz film promowany (Hero)**

Zwraca dane głównego filmu wyświetlanego na banerze strony głównej.

- **URL:** `/api/movies/hero`
- **Metoda:** `GET`
- **Odpowiedź (200 OK):**
  {
  "id": 1,
  "title": "Gladiator II",
  "description": "Kontynuacja kultowego hitu...",
  "poster_url": "https://example.com/poster.jpg",
  "is_hero": true,
  "created_at": "2026-06-13T15:00:00.000000Z",
  "updated_at": "2026-06-13T15:00:00.000000Z"
  }

### **Filmy aktualnie grane (Now Playing)**

Zwraca listę filmów, które są obecnie emitowane w kinie.

- **URL:** `/api/movies/now-playing`
- **Metoda:** `GET`
- **Odpowiedź (200 OK):**
  [
  {
  "id": 2,
  "title": "Diuna: Część Druga",
  "description": "Następny rozdział sagi...",
  "poster_url": "https://example.com/diuna2.jpg",
  "status": "now-playing"
  },
  {
  "id": 3,
  "title": "Furiosa: Saga Mad Max",
  "description": "Młoda Furiosa zostaje porwana...",
  "poster_url": "https://example.com/furiosa.jpg",
  "status": "now-playing"
  }
  ]

### **Zapowiedzi kinowe (Upcoming)**

Zwraca listę filmów, których premiera dopiero się odbędzie.

- **URL:** `/api/movies/upcoming`
- **Metoda:** `GET`
- **Odpowiedź (200 OK):**
  [
  {
  "id": 5,
  "title": "Avatar 3",
  "description": "Dalsze losy na Pandorze...",
  "poster_url": "https://example.com/avatar3.jpg",
  "status": "upcoming"
  }
  ]

### **Szczegóły filmu**

Pobiera pełne dane o wybranym filmie na podstawie jego ID.

- **URL:** `/api/movies/{id}`
- **Metoda:** `GET`
- **Odpowiedź (200 OK):**
{
    "id": 1,
    "title": "Deadpool & Wolverine",
    "description": "Wolverine leczy rany, gdy krzyżuje ścieżki z pyskatym Deadpoolem. Łączą siły, by pokonać wspólnego wroga w uniwersum Marvela.",
    "rate": 4.7,
    "genre": "Akcja",
    "duration": 127,
    "releaseDate": "2024-07-26T00:00:00.000000Z",
    "created_at": "2026-06-14T15:35:51.000000Z",
    "updated_at": "2026-06-14T15:35:51.000000Z",
    "posterUrl": "https://krogbicpcplcdgiyzudj.supabase.co/storage/v1/object/public/movie-media/Deadpool%20&%20Wolverine/Plakat.jpg",
    "bannerUrl": "https://krogbicpcplcdgiyzudj.supabase.co/storage/v1/object/public/movie-media/Deadpool%20&%20Wolverine/Kafelek.jpg",
    "heroUrl": "https://krogbicpcplcdgiyzudj.supabase.co/storage/v1/object/public/movie-media/Deadpool%20&%20Wolverine/Hero.jpg",
    "trailerUrl": null
}
- **Odpowiedź błędu (404 Not Found):**
  Gdy film o podanym ID nie istnieje.

### **Seanse przypisane do filmu**

Zwraca listę wszystkich zaplanowanych seansów dla wybranego filmu, posortowaną chronologicznie.

- **URL:** `/api/movies/{movieId}/shows`
- **Metoda:** `GET`
- **Odpowiedź (200 OK):**
[
    {
        "id": 12,
        "movieId": 1,
        "startDate": "2026-06-10 12:48:00",
        "endDate": "2026-06-10 14:55:00",
        "created_at": null,
        "updated_at": null
    },
    {
        "id": 14,
        "movieId": 1,
        "startDate": "2026-06-10 18:23:00",
        "endDate": "2026-06-10 20:30:00",
        "created_at": null,
        "updated_at": null
    }
]

---

## 2. Autentykacja & Użytkownicy (Laravel Sanctum)

### **Rejestracja nowego użytkownika**

Tworzy nowe konto użytkownika w bazie danych, loguje je i zwraca token API.

- **URL:** `/api/register`
- **Metoda:** `POST`
- **Body (JSON):**
  {
  "firstName": "janusz",
  "lastName": "nowak",
  "email": "janusz.nowak@example.com",
  "password": "secretpassword123",
  "password_confirmation": "secretpassword123"
  }
- **Odpowiedź (201 Created):**
  {
  "access_token": "1|VNgbdt5RVcJIJKiTyjpD8Qb9tW54qzQsiHanNalA678d82c3",
  "token_type": "Bearer",
  "user": {
  "firstName": "janusz",
  "lastName": "nowak",
  "email": "janusz.nowak@example.com",
  "updated_at": "2026-06-13T15:59:08.000000Z",
  "created_at": "2026-06-13T15:59:08.000000Z",
  "id": 4
  }
  }

### **Logowanie użytkownika**

Weryfikuje dane uwierzytelniające i generuje nowy token dostępu dla użytkownika.

- **URL:** `/api/login`
- **Metoda:** `POST`
- **Body (JSON):**
  {
  "email": "janusz.nowak@example.com",
  "password": "secretpassword123"
  }
- **Odpowiedź (200 OK):**
  {
  "access_token": "2|XyZabcZJIJKiTyjpD8Qb9tW54qzQsiHanNalA678d82c3",
  "token_type": "Bearer",
  "user": {
  "id": 4,
  "firstName": "janusz",
  "lastName": "nowak",
  "email": "janusz.nowak@example.com"
  }
  }
- **Odpowiedź błędu (401 Unauthorized):**
  {
  "message": "Błędne dane logowania"
  }

### **Wylogowanie (Trasa Chroniona)**

Unieważnia i usuwa aktualny token API zalogowanego użytkownika.

- **URL:** `/api/logout`
- **Metoda:** `POST`
- **Nagłówki (Headers):** `Authorization: Bearer <twój_access_token>`
- **Odpowiedź (200 OK):**
  {
  "message": "Pomyślnie wylogowano"
  }
- **Odpowiedź błędu (401 Unauthorized):**
  {
  "message": "Unauthenticated."
  }
## 3. Seanse & Miejsca (Trasy Publiczne)

### **Pobierz miejsca dla seansu**

Zwraca listę wszystkich miejsc w kinie wraz z informacją o ich dostępności dla wybranego seansu.

- **URL:** `/api/shows/{showId}/seats`
- **Metoda:** `GET`
- **Parametry URL:**
  | Parametr | Typ | Opis |
  |----------|-----|------|
  | `showId` | integer | ID seansu |
- **Odpowiedź (200 OK):**
```json
{
  "show_id": 1,
  "seats": [
    {
      "id": 1,
      "row": 1,
      "spot": 1,
      "type": "Normalny",
      "is_available": true
    },
    {
      "id": 2,
      "row": 1,
      "spot": 2,
      "type": "VIP",
      "is_available": false
    }
  ]
}
```

> **Uwaga:** Miejsce ma `is_available: false`, jeśli posiada aktywną rezerwację (status inny niż `Anulowane`) dla danego seansu.

---

## 4. Rezerwacje (Trasy Chronione)

### **Złóż rezerwację**

Tworzy nowe zamówienie wraz z rezerwacjami dla wybranych miejsc na dany seans. Endpoint jest chroniony — wymagane jest uwierzytelnienie tokenem Sanctum.

- **URL:** `/api/reservations`
- **Metoda:** `POST`
- **Nagłówki (Headers):** `Authorization: Bearer <twój_access_token>`
- **Body (JSON):**
```json
{
  "showId": 1,
  "seatIds": [3, 7, 12]
}
```

| Pole | Typ | Wymagane | Opis |
|------|-----|----------|------|
| `showId` | integer | ✅ | ID seansu, na który składana jest rezerwacja |
| `seatIds` | integer[] | ✅ | Tablica ID miejsc (min. 1 miejsce) |

- **Odpowiedź (201 Created):**
```json
{
  "message": "Rezerwacja została pomyślnie złożona!",
  "order_id": 42,
  "total_price": 110.00
}
```

- **Odpowiedź błędu (400 Bad Request)** — gdy jedno lub więcej miejsc jest już zajętych:
```json
{
  "message": "Jedno lub więcej wybranych miejsc jest już zajętych!"
}
```

- **Odpowiedź błędu (422 Unprocessable Entity)** — gdy dane wejściowe nie przeszły walidacji:
```json
{
  "errors": {
    "showId": ["The show id field is required."],
    "seatIds": ["The seat ids field is required."]
  }
}
```

- **Odpowiedź błędu (401 Unauthorized)** — gdy brak lub nieprawidłowy token:
```json
{
  "message": "Unauthenticated."
}
```

- **Odpowiedź błędu (500 Internal Server Error)** — gdy wystąpił nieoczekiwany błąd serwera:
```json
{
  "message": "Wystąpił błąd podczas składania rezerwacji.",
  "error": "Szczegóły błędu..."
}
```

> **Cennik miejsc:**
> | Typ miejsca | Cena |
> |-------------|------|
> | Normalny | 25,00 zł |
> | Premium | 35,00 zł |
> | VIP | 50,00 zł |
>
> `total_price` jest obliczany automatycznie na podstawie typów wybranych miejsc.

### Bilety użytkownika

#### Pobierz aktywne bilety zalogowanego użytkownika
Zwraca listę rezerwacji na seanse, które jeszcze się nie zakończyły (data zakończenia seansu jest w przyszłości). Wymaga tokenu autoryzacji.

* **URL:** `/api/user/tickets/active`
* **Metoda:** `GET`
* **Uwierzytelnianie:** `Bearer Token` (Sanctum)

**Nagłówki:**
```http
Authorization: Bearer <twój_token_sanctum>
Accept: application/json
```

- **Odpowiedź (200 OK):**
```json
{
    "success": true,
    "data": [
        {
            "reservation_id": 1,
            "order_id": 12,
            "movie_id": 3,
            "movie_title": "Incepcja",
            "movie_poster": "",
            "movie_duration": 148,
            "show_start": "2026-06-25 20:00:00",
            "show_end": "2026-06-25 22:28:00",
            "seat_row": 5,
            "seat_spot": 12,
            "seat_type": "VIP"
        }
    ]
}
```
---