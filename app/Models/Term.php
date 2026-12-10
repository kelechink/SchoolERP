<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Term extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $table = 'terms';

    protected $fillable = ['academic_session_id', 'number', 'name', 'starts_on', 'ends_on', 'next_term_starts_on', 'is_current', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'next_term_starts_on' => 'date',
            'is_current' => 'boolean',
            'closed_at' => 'datetime',
            'number' => 'integer',
        ];
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /** The term after this one: the next in the session, or the first of the next session. */
    public function following(): ?self
    {
        $this->loadMissing('academicSession');
        $next = static::where('academic_session_id', $this->academic_session_id)->where('number', '>', $this->number)->orderBy('number')->first();
        if ($next) {
            return $next;
        }
        $session = AcademicSession::where('starts_on', '>', $this->academicSession->starts_on)->orderBy('starts_on')->first();

        return $session ? static::where('academic_session_id', $session->id)->orderBy('number')->first() : null;
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public static function current(): ?self
    {
        return static::where('is_current', true)->first();
    }

    public function makeCurrent(): void
    {
        static::where('id', '!=', $this->id)->update(['is_current' => false]);
        $this->update(['is_current' => true]);
        $this->academicSession->makeCurrent();
    }

    public function label(): string
    {
        return $this->name.', '.$this->academicSession->name;
    }
}
