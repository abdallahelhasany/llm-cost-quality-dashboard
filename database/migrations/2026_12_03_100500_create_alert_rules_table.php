<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('feature', 120)->nullable();
            $table->decimal('threshold', 14, 4);
            $table->unsignedInteger('min_signals')->default(5);
            $table->boolean('enabled')->default(true);
            $table->string('notify_email', 190)->nullable();
            $table->string('status', 12)->default('ok');
            $table->dateTime('status_changed_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_rules');
    }
};
