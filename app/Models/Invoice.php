<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['student_id', 'term_id', 'number', 'status', 'carried_to_invoice_id', 'due_on', 'created_by'];

    protected function casts(): array
    {
        return ['due_on' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('sort')->orderBy('id');
    }

    public function instalments(): HasMany
    {
        return $this->hasMany(Instalment::class)->orderBy('due_on');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('status', 'open');
    }

    public function totalKobo(): int
    {
        return (int) $this->lines->sum('amount_kobo');
    }

    public function discountKobo(): int
    {
        return (int) $this->lines->sum('discount_kobo');
    }

    public function paidKobo(): int
    {
        return (int) $this->lines->sum('paid_kobo');
    }

    public function balanceKobo(): int
    {
        return (int) $this->lines->sum(fn (InvoiceLine $l) => $l->balanceKobo());
    }

    /** Refresh status from the lines: open until every line is paid. */
    public function settle(): void
    {
        if (in_array($this->status, ['open', 'paid'], true)) {
            $this->update(['status' => $this->load('lines')->balanceKobo() === 0 ? 'paid' : 'open']);
        }
    }
}
