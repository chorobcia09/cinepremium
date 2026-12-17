<?php

use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D3 Zamówienia, rezerwacje, zwroty: agregat Order
 * (Order, OrderStatusHistory, Payment, Reservation, Refund).
 * Źródło: docs/spec/03-data-model.md (2.4.4, Z1–Z14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 20)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('screening_id')->constrained('screenings')->restrictOnDelete();
            $table->string('status', 40);
            $table->timestampTz('created_at');
            $table->timestampTz('expires_at');

            $table->unique(['id', 'screening_id']); // cel klucza złożonego FK1 (R4, Z7)
            $table->index('user_id');
            $table->index(['status', 'expires_at']); // zadanie wygaszania (FR-PAY-05)
        });
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN ('.OrderStatus::sqlList().'))');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_expires_check CHECK (expires_at = created_at + interval '17 minutes')");

        Schema::create('order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->string('changed_by', 15); // bez FK do users, żeby anonimizacja nie zmieniała historii (FR-AUTH-14)
            $table->timestampTz('changed_at');

            $table->index(['order_id', 'changed_at']);
        });
        $pairs = collect(OrderStatus::transitionPairs())
            ->filter(fn (array $p) => $p[0] !== null)
            ->map(fn (array $p) => "('{$p[0]}', '{$p[1]}')")
            ->implode(', ');
        $initial = OrderStatus::initial()->value;
        DB::statement("ALTER TABLE order_status_history ADD CONSTRAINT osh_transition_check CHECK (
            (from_status IS NULL AND to_status = '{$initial}') OR ((from_status, to_status) IN ({$pairs}))
        )");
        DB::statement('ALTER TABLE order_status_history ADD CONSTRAINT osh_changed_by_check CHECK (changed_by IN ('.ChangeSource::sqlList().'))');
        // Z14: wpisy historii są tylko dopisywane.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION order_status_history_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'order_status_history is append-only (Z14)';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER order_status_history_no_change
                BEFORE UPDATE OR DELETE ON order_status_history
                FOR EACH ROW EXECUTE FUNCTION order_status_history_append_only();
        SQL);

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('p24_session_id', 100)->unique();
            $table->bigInteger('p24_order_id')->nullable()->unique();
            $table->decimal('amount_pln', 10, 2);
            $table->string('status', 15);
            $table->timestampTz('created_at');
            $table->timestampTz('approved_at')->nullable();
            $table->smallInteger('notification_count')->default(0);

            $table->index('order_id');
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount_pln > 0)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('.PaymentStatus::sqlList().'))');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_notification_count_check CHECK (notification_count BETWEEN 0 AND 999)');
        // NFR-BEZ-05: amount_pln jest niezmienna po zapisie.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION payments_amount_immutable() RETURNS trigger AS $$
            BEGIN
                IF NEW.amount_pln <> OLD.amount_pln THEN
                    RAISE EXCEPTION 'payments.amount_pln is immutable (NFR-BEZ-05)';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER payments_amount_no_change
                BEFORE UPDATE OF amount_pln ON payments
                FOR EACH ROW EXECUTE FUNCTION payments_amount_immutable();
        SQL);

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->foreignId('screening_id')->constrained('screenings')->restrictOnDelete();
            $table->foreignId('seat_id')->constrained('seats')->restrictOnDelete();
            $table->decimal('unit_price_pln', 8, 2);
            $table->string('status', 15);

            // FK1 złożony (R4, Z7): seans rezerwacji zgodny z seansem zamówienia.
            $table->foreign(['order_id', 'screening_id'])->references(['id', 'screening_id'])->on('orders')->restrictOnDelete();
            $table->unique(['order_id', 'seat_id']); // FR-RES-03
        });
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_price_check CHECK (unit_price_pln > 0)');
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_status_check CHECK (status IN ('.ReservationStatus::sqlList().'))');
        // NFR-NIE-01, CB-02: najwyżej jedna rezerwacja Zarezerwowane na miejsce na seansie.
        DB::statement("CREATE UNIQUE INDEX reservations_active_seat_unique ON reservations (screening_id, seat_id) WHERE status = '".ReservationStatus::Reserved->value."'");

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->unique()->constrained('payments')->restrictOnDelete();
            $table->string('reason', 25);
            $table->string('status', 15);
            $table->string('p24_refund_id', 100)->nullable()->unique();
            $table->smallInteger('attempt_count')->default(0);
            $table->timestampTz('completed_at')->nullable();
        });
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_reason_check CHECK (reason IN ('.RefundReason::sqlList().'))');
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_status_check CHECK (status IN ('.RefundStatus::sqlList().'))');
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_attempt_count_check CHECK (attempt_count BETWEEN 0 AND 3)'); // Z5
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('reservations');
        DB::unprepared('DROP TABLE IF EXISTS payments; DROP FUNCTION IF EXISTS payments_amount_immutable();');
        DB::unprepared('DROP TABLE IF EXISTS order_status_history; DROP FUNCTION IF EXISTS order_status_history_append_only();');
        Schema::dropIfExists('orders');
    }
};
