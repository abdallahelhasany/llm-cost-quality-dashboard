<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('model_prices', function (Blueprint $table) {
            $table->id();
            $table->string('model', 120);
            $table->decimal('input_per_million', 14, 6);
            $table->decimal('output_per_million', 14, 6);
            $table->dateTime('effective_from');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['model', 'effective_from'], 'model_prices_model_effective_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('model_prices');
    }
};
