<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/** A saved answer to a common question, shared by pupils at one class level. */
class StudyAnswer extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['level', 'question_key', 'question', 'answer', 'uses'];

    protected $attributes = ['uses' => 0];
}
