<?php

use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use App\Enums\ScreeningStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D2 Repertuar, sale, miejsca, cennik: Hall, PricingZone, Seat, Movie, Screening.
 * Źródło: docs/spec/03-data-model.md (2.4.4). Wszystkie FK: ON DELETE RESTRICT.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('halls', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
        });

        Schema::create('pricing_zones', function (Blueprint $table) {
            $table->string('zone_code', 10)->primary();
            $table->decimal('current_price_pln', 8, 2);
        });
        DB::statement('ALTER TABLE pricing_zones ADD CONSTRAINT pricing_zones_code_check CHECK (zone_code IN ('.PricingZoneCode::sqlList().'))');
        DB::statement('ALTER TABLE pricing_zones ADD CONSTRAINT pricing_zones_price_check CHECK (current_price_pln > 0)');

        // Wartości początkowe z migracji startowej: 25,00 / 35,00 / 50,00 PLN.
        DB::table('pricing_zones')->insert([
            ['zone_code' => PricingZoneCode::Normal->value, 'current_price_pln' => '25.00'],
            ['zone_code' => PricingZoneCode::Premium->value, 'current_price_pln' => '35.00'],
            ['zone_code' => PricingZoneCode::Vip->value, 'current_price_pln' => '50.00'],
        ]);

        Schema::create('seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hall_id')->constrained('halls')->restrictOnDelete();
            $table->string('row_label', 3);
            $table->smallInteger('seat_number');
            $table->smallInteger('grid_row');
            $table->smallInteger('grid_column');
            $table->string('zone_code', 10);
            $table->string('pool_status', 20);

            $table->foreign('zone_code')->references('zone_code')->on('pricing_zones')->restrictOnDelete();
            $table->unique(['hall_id', 'row_label', 'seat_number']);
            $table->unique(['hall_id', 'grid_row', 'grid_column']);
        });
        DB::statement("ALTER TABLE seats ADD CONSTRAINT seats_row_label_check CHECK (row_label ~ '^[A-Za-z0-9]{1,3}$')");
        DB::statement('ALTER TABLE seats ADD CONSTRAINT seats_seat_number_check CHECK (seat_number BETWEEN 1 AND 999)');
        DB::statement('ALTER TABLE seats ADD CONSTRAINT seats_grid_check CHECK (grid_row BETWEEN 1 AND 999 AND grid_column BETWEEN 1 AND 999)');
        DB::statement('ALTER TABLE seats ADD CONSTRAINT seats_pool_status_check CHECK (pool_status IN ('.PoolStatus::sqlList().'))');

        Schema::create('movies', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->text('description');
            $table->string('genre', 100);
            $table->smallInteger('duration_min');
            $table->decimal('rating', 3, 1);
            $table->date('release_date');
            $table->string('poster_url', 500);
            $table->string('banner_url', 500);
            $table->string('trailer_url', 500);
            $table->string('featured_image_url', 500)->nullable();
            $table->boolean('is_active')->default(true);

            $table->index('release_date');
        });
        DB::statement('ALTER TABLE movies ADD CONSTRAINT movies_duration_check CHECK (duration_min BETWEEN 1 AND 999)');
        DB::statement('ALTER TABLE movies ADD CONSTRAINT movies_rating_check CHECK (rating BETWEEN 0 AND 10)');

        Schema::create('screenings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('movie_id')->constrained('movies')->restrictOnDelete();
            $table->foreignId('hall_id')->constrained('halls')->restrictOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 15);

            $table->index(['hall_id', 'starts_at']);
            $table->index(['movie_id', 'starts_at']);
        });
        DB::statement('ALTER TABLE screenings ADD CONSTRAINT screenings_time_check CHECK (starts_at < ends_at)');
        DB::statement('ALTER TABLE screenings ADD CONSTRAINT screenings_status_check CHECK (status IN ('.ScreeningStatus::sqlList().'))');
        // FR-ADM-04, Z13: przedziały [starts_at, ends_at + 15 min] Zaplanowanych seansów jednej sali nie mogą się nakładać.
        // Koniec przedziału otwarty, więc seans zaczynający się dokładnie 15 min po końcu poprzedniego jest dozwolony (minimalna przerwa 15 min).
        // Przedział liczony w UTC (AT TIME ZONE 'UTC'), bo wyrażenie indeksu musi być IMMUTABLE, a timestamptz + interval nim nie jest.
        DB::statement("ALTER TABLE screenings ADD CONSTRAINT screenings_no_overlap EXCLUDE USING gist (
            hall_id WITH =,
            tsrange(starts_at AT TIME ZONE 'UTC', (ends_at AT TIME ZONE 'UTC') + interval '15 minutes', '[)') WITH &&
        ) WHERE (status = '".ScreeningStatus::Scheduled->value."')");
    }

    public function down(): void
    {
        Schema::dropIfExists('screenings');
        Schema::dropIfExists('movies');
        Schema::dropIfExists('seats');
        Schema::dropIfExists('pricing_zones');
        Schema::dropIfExists('halls');
    }
};
