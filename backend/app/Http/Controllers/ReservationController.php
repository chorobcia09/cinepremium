<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Reservation;
use App\Models\Seat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ReservationController extends Controller
{
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'showId' => 'required|exists:shows,id',
            'seatIds' => 'required|array|min:1',
            'seatIds.*' => 'exists:seats,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $userId = $request->user()->id;

        DB::beginTransaction();

        try {
            $alreadyReserved = Reservation::where('showId', $request->showId)
                ->whereIn('seatId', $request->seatIds)
                ->where('status', '!=', 'Anulowane')
                ->exists();

            if ($alreadyReserved) {
                return response()->json(['message' => 'Jedno lub więcej wybranych miejsc jest już zajętych!'], 400);
            }

            $seats = Seat::whereIn('id', $request->seatIds)->get();
            $totalPrice = 0;

            foreach ($seats as $seat) {
                switch ($seat->type) {
                    case 'VIP':
                        $totalPrice += 50.00;
                        break;
                    case 'Premium':
                        $totalPrice += 35.00;
                        break;
                    case 'Normalny':
                    default:
                        $totalPrice += 25.00;
                        break;
                }
            }

            $order = Order::create([
                'clientId' => $userId,
                'totalPrice' => $totalPrice,
                'status' => 'Opłacone'
            ]);

            foreach ($request->seatIds as $seatId) {
                Reservation::create([
                    'showId' => $request->showId,
                    'seatId' => $seatId,
                    'orderId' => $order->id,
                    'status' => 'Zarezerwowane'
                ]);
            }

            DB::commit();

            return response()->json([
                'message' => 'Rezerwacja została pomyślnie złożona!',
                'order_id' => $order->id,
                'total_price' => $totalPrice
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Wystąpił błąd podczas składania rezerwacji.', 'error' => $e->getMessage()], 500);
        }
    }
}
