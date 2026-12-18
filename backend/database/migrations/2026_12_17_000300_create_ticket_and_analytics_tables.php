<?php

use App\Enums\AnalyticsEventType;
use App\Enums\DeliveryStatus;
use App\Enums\TicketStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D4 Bilety (Ticket, TicketDelivery) oraz D5 Zdarzenia KPI i raporty kasowe (AnalyticsEvent, BoxOfficeReport).
 * Źródło: docs/spec/03-data-model.md (2.4.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->unique()->constrained('reservations')->restrictOnDelete();
            $table->string('ticket_code', 20)->unique();
            $table->char('qr_code_hash', 64)->unique();
            $table->string('status', 15);
            $table->timestampTz('scanned_at')->nullable();
        });
        DB::statement('ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (status IN ('.TicketStatus::sqlList().'))');
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_scanned_check CHECK ((status = '".TicketStatus::Used->value."') = (scanned_at IS NOT NULL))");

        Schema::create('ticket_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('status', 15);
            $table->smallInteger('attempt_count')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->string('error_code', 50)->nullable();

            $table->index(['order_id', 'sent_at']);
        });
        DB::statement('ALTER TABLE ticket_deliveries ADD CONSTRAINT ticket_deliveries_status_check CHECK (status IN ('.DeliveryStatus::sqlList().'))');
        DB::statement('ALTER TABLE ticket_deliveries ADD CONSTRAINT ticket_deliveries_attempt_check CHECK (attempt_count BETWEEN 0 AND 999)');

        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->char('session_hash', 64);
            $table->string('event_type', 20);
            $table->integer('duration_sec')->nullable();
            $table->timestampTz('created_at');

            $table->index(['event_type', 'created_at']);
        });
        DB::statement('ALTER TABLE analytics_events ADD CONSTRAINT analytics_events_type_check CHECK (event_type IN ('.AnalyticsEventType::sqlList().'))');
        DB::statement('ALTER TABLE analytics_events ADD CONSTRAINT analytics_events_duration_check CHECK (duration_sec BETWEEN 0 AND 86400)');

        Schema::create('box_office_reports', function (Blueprint $table) {
            $table->id();
            $table->date('report_date')->unique(); // Z8: jeden raport na dobę
            $table->integer('ticket_count');
            $table->decimal('revenue_pln', 12, 2);
            $table->foreignId('entered_by_id')->constrained('users')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE box_office_reports ADD CONSTRAINT box_office_reports_values_check CHECK (ticket_count >= 0 AND revenue_pln >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('box_office_reports');
        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('ticket_deliveries');
        Schema::dropIfExists('tickets');
    }
};
