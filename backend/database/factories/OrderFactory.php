<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Screening;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Surowy rekord zamówienia do testów schematu. Logika biznesowa tworzy zamówienia przez ReservationService.
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        $created = now();

        return [
            'order_number' => 'T-'.Str::upper(Str::random(10)),
            'user_id' => User::factory(),
            'screening_id' => Screening::factory(),
            'status' => OrderStatus::PendingPayment,
            'created_at' => $created,
            'expires_at' => $created->addMinutes(Order::EXPIRY_MINUTES),
        ];
    }
}
