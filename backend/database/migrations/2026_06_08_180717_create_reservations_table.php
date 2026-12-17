<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            // Trzy klucze obce zgodnie z Twoim schematem
            $table->foreignId('showId')->constrained('shows')->onDelete('cascade');
            $table->foreignId('seatId')->constrained('seats')->onDelete('cascade');
            $table->foreignId('orderId')->constrained('orders')->onDelete('cascade');
            $table->string('status');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
