<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_rule_id')->constrained('alert_rules')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->date('day');
            $table->decimal('observed', 16, 6);
            $table->decimal('threshold', 14, 4);
            $table->json('details')->nullable();
            $table->dateTime('notified_at')->nullable();
            $table->timestamps();

            $table->unique(['alert_rule_id', 'kind', 'day'], 'alert_events_once_per_day');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_events');
    }
};
