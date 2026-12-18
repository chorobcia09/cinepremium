<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * D2 Hall – korzeń agregatu Hall (z Seat).
 *
 * @property int $id
 * @property string $name
 */
class Hall extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['name'];

    /** R12 */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    /** R11 */
    public function screenings(): HasMany
    {
        return $this->hasMany(Screening::class);
    }
}
