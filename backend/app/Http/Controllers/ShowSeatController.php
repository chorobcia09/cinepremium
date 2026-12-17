<?php

namespace App\Http\Controllers;

use App\Models\Seat;
use App\Models\Reservation;
use Illuminate\Http\Request;

class ShowSeatController extends Controller
{
    public function getSeatsForShow($showId)
    {
        $allSeats = Seat::all();

        $reservedSeatIds = Reservation::where('showId', $showId)
            ->where('status', '!=', 'Anulowane')
            ->pluck('seatId')
            ->toArray();

        $seatsWithStatus = $allSeats->map(function ($seat) use ($reservedSeatIds) {
            return [
                'id' => $seat->id,
                'row' => $seat->row,
                'spot' => $seat->spot,
                'type' => $seat->type,
                'is_available' => !in_array($seat->id, $reservedSeatIds)
            ];
        });

        return response()->json([
            'show_id' => (int)$showId,
            'seats' => $seatsWithStatus
        ], 200);
    }
}
