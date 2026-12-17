<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @method static \Illuminate\Database\Eloquent\Builder|Reservation create(array $attributes = [])
 * @method static \Illuminate\Database\Eloquent\Builder|Reservation where(string $column, mixed $operator = null, mixed $value = null)
 */
class Reservation extends Model
{
    use HasFactory;

    protected $table = 'reservations';

    protected $fillable = [
        'showId',
        'seatId',
        'orderId',
        'status',
    ];
}