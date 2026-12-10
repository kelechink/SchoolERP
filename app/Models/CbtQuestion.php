<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CbtQuestion extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['subject_id', 'school_class_id', 'topic', 'body', 'options', 'answer', 'explanation', 'difficulty', 'source', 'lesson_note_id', 'created_by'];

    protected function casts(): array
    {
        return ['options' => 'array', 'answer' => 'integer'];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function lessonNote(): BelongsTo
    {
        return $this->belongsTo(LessonNote::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }
}
