<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('llm_calls', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->nullable()->unique();
            $table->string('model', 120);
            $table->string('feature', 120);
            $table->unsignedInteger('prompt_tokens');
            $table->unsignedInteger('completion_tokens');
            $table->unsignedInteger('latency_ms');
            $table->boolean('errored')->default(false);
            $table->string('error_message', 500)->nullable();
            $table->dateTime('called_at');
            $table->foreignId('model_price_id')->nullable()->constrained('model_prices')->nullOnDelete();
            $table->decimal('cost_usd', 16, 8)->nullable();
            $table->timestamps();

            $table->index('called_at');
            $table->index(['feature', 'called_at']);
            $table->index(['model', 'called_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('llm_calls');
    }
};
