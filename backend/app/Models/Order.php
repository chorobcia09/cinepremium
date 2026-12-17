<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @method static \Illuminate\Database\Eloquent\Builder|Order create(array $attributes = [])
 */
class Order extends Model
{
    use HasFactory; // Ta linijka odpowiada za fabryki i metody budowania obiektów

    protected $table = 'orders';

    protected $fillable = [
        'clientId',
        'totalPrice',
        'status',
    ];

    protected $casts = [
        'clientId' => 'integer',
        'totalPrice' => 'double',
    ];
}