<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Movie extends Model
{
    use HasFactory;

    protected $table = 'movies'; 

    protected $fillable = [
        'title',
        'description',
        'rate',
        'genre',
        'duration',
        'releaseDate',
        'posterUrl',
        'bannerUrl',
        'heroUrl',
        'trailerUrl'
    ];

    protected $casts = [
        'releaseDate' => 'date',
        'rate' => 'float',
        'duration' => 'integer',
    ];
    
    public function shows(): HasMany
    {
        return $this->hasMany(Show::class, 'movieId');
    }
}