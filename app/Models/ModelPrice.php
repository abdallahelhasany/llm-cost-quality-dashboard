<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModelPrice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'effective_from' => 'datetime',
            'input_per_million' => 'decimal:6',
            'output_per_million' => 'decimal:6',
        ];
    }
}
