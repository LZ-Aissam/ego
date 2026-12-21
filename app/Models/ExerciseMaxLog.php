<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un changement de 1RM estimé ou de Training Max, avec sa raison (écrit par ExerciseMax::booted()). */
class ExerciseMaxLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['e1rm_before' => 'float', 'e1rm_after' => 'float', 'tm_before' => 'float', 'tm_after' => 'float'];
    }
}
