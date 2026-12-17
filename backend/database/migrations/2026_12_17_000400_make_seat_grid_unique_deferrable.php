<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Unikalność pozycji miejsca na siatce (hall_id, grid_row, grid_column) z 2.4.4 pozostaje bez zmian, ale staje się
 * odraczalna (DEFERRABLE INITIALLY IMMEDIATE). Dzięki temu zbiorcza edycja układu sali (FR-ADM-01) może zamienić miejsca
 * pozycjami w jednej transakcji: sprawdzenie następuje na końcu, a poza tą operacją ograniczenie działa natychmiast.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE seats DROP CONSTRAINT seats_hall_id_grid_row_grid_column_unique');
        DB::statement('ALTER TABLE seats ADD CONSTRAINT seats_hall_grid_unique UNIQUE (hall_id, grid_row, grid_column) DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE seats DROP CONSTRAINT seats_hall_grid_unique');
        DB::statement('ALTER TABLE seats ADD CONSTRAINT seats_hall_id_grid_row_grid_column_unique UNIQUE (hall_id, grid_row, grid_column)');
    }
};
