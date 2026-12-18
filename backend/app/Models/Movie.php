<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * D2 Movie.
 *
 * @property int $id
 * @property string $title
 * @property string $description
 * @property string $genre
 * @property int $duration_min
 * @property string $rating
 * @property CarbonImmutable $release_date
 * @property string $poster_url
 * @property string $banner_url
 * @property string $trailer_url
 * @property string|null $featured_image_url
 * @property bool $is_active
 */
class Movie extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'title', 'description', 'genre', 'duration_min', 'rating', 'release_date',
        'poster_url', 'banner_url', 'trailer_url', 'featured_image_url', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'duration_min' => 'integer',
            'rating' => 'decimal:1',
            'release_date' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    /** R10 */
    public function screenings(): HasMany
    {
        return $this->hasMany(Screening::class);
    }
}
