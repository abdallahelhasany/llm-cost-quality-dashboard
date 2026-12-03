<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('llm_call_id')->constrained('llm_calls')->cascadeOnDelete();
            $table->string('source', 10);
            $table->string('evaluator', 120)->default('');
            $table->boolean('passed');
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['llm_call_id', 'source', 'evaluator'], 'call_feedback_unique');
            $table->index(['source', 'passed']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_feedback');
    }
};
