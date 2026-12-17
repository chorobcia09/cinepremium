<?php

namespace App\Services\Reservation;

use App\Models\Screening;
use App\Models\Seat;
use Illuminate\Support\Collection;

/** zweryfikowany_wybór (P4.1): @screening_id + 1{miejsce + cena strefy}. @property array<int, string> $prices seatId → cena. */
final readonly class VerifiedSelection
{
    /**
     * @param  Collection<int, Seat>  $seats
     * @param  array<int, string>  $prices
     */
    public function __construct(
        public Screening $screening,
        public Collection $seats,
        public array $prices,
    ) {}
}
