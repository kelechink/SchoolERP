<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Department extends Model
{
    use BelongsToSchool, HasPublicUlid, LogsActivity;

    public const KINDS = [
        'management' => 'Management',
        'academic' => 'Academic',
        'finance' => 'Finance',
        'administration' => 'Administration',
        'support' => 'Support services',
    ];

    /** Every new school starts with these. [name, code, kind, description] */
    public const DEFAULTS = [
        ['Management', 'MGT', 'management', 'Proprietor, principal and vice principals.'],
        ['Finance', 'FIN', 'finance', 'Bursary and accounts: fees, payments, receipts, debtors and payroll.'],
        ['Administration', 'ADM', 'administration', 'Admissions, records, front desk and HR.'],
        ['Sciences', 'SCI', 'academic', 'Mathematics, sciences, technology and ICT teachers.'],
        ['Languages', 'LAN', 'academic', 'English, literature, French and Nigerian languages.'],
        ['Humanities', 'HUM', 'academic', 'Social sciences, business and religious studies.'],
        ['Early Years and Primary', 'EYP', 'academic', 'Creche, nursery and primary class teachers.'],
        ['Student Welfare', 'SWF', 'support', 'Guidance and counselling, sick bay and boarding.'],
        ['Facilities and Support', 'FAC', 'support', 'Store, transport, security, kitchen and maintenance.'],
    ];

    protected $fillable = ['name', 'code', 'kind', 'head_staff_id', 'description'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'code', 'kind', 'head_staff_id'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function staff(): HasMany
    {
        return $this->hasMany(Staff::class);
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'head_staff_id');
    }

    public static function createDefaults(): void
    {
        foreach (self::DEFAULTS as [$name, $code, $kind, $description]) {
            self::firstOrCreate(['name' => $name], ['code' => $code, 'kind' => $kind, 'description' => $description]);
        }
    }
}
