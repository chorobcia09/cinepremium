<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class TicketController extends Controller
{
    public function getActiveTickets(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $activeTickets = DB::table('orders')
            ->join('reservations', 'orders.id', '=', 'reservations.orderId')
            ->join('shows', 'reservations.showId', '=', 'shows.id')
            ->join('seats', 'reservations.seatId', '=', 'seats.id')
            ->join('movies', 'shows.movieId', '=', 'movies.id')
            ->where('orders.clientId', $userId)
            ->where('orders.status', '=', 'Opłacone')
            ->where('shows.endDate', '>=', Carbon::now()->toDateTimeString())
            ->select(
                'reservations.id as reservation_id',
                'orders.id as order_id',
                'movies.id as movie_id',
                'movies.title as movie_title',
                'movies.posterUrl as movie_poster',
                'movies.duration as movie_duration',
                'shows.startDate as show_start',
                'shows.endDate as show_end',
                'seats.row as seat_row',
                'seats.spot as seat_spot',
                'seats.type as seat_type'
            )
            ->orderBy('shows.startDate', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $activeTickets
        ]);
    }
}
