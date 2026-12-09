<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Departments become records: each staff member belongs to one, and each has a head. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('code', 12)->nullable();
            $table->string('kind', 20)->default('academic'); // management, academic, finance, administration, support
            $table->foreignId('head_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('description')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });

        Schema::table('staff', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('job_title')->constrained()->nullOnDelete();
        });

        // Turn existing free-text departments into records.
        $rows = DB::table('staff')->whereNotNull('department')->where('department', '!=', '')->get(['id', 'school_id', 'department']);
        foreach ($rows->groupBy(fn ($r) => $r->school_id.'|'.trim($r->department)) as $group) {
            $first = $group->first();
            $id = DB::table('departments')->where(['school_id' => $first->school_id, 'name' => trim($first->department)])->value('id')
                ?? DB::table('departments')->insertGetId([
                    'ulid' => (string) Str::ulid(), 'school_id' => $first->school_id, 'name' => trim($first->department),
                    'kind' => 'academic', 'created_at' => now(), 'updated_at' => now(),
                ]);
            DB::table('staff')->whereIn('id', $group->pluck('id'))->update(['department_id' => $id]);
        }

        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn('department');
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->string('department', 60)->nullable();
        });
        foreach (DB::table('staff')->whereNotNull('department_id')->get(['id', 'department_id']) as $s) {
            DB::table('staff')->where('id', $s->id)->update(['department' => DB::table('departments')->where('id', $s->department_id)->value('name')]);
        }
        Schema::table('staff', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
        });
        Schema::dropIfExists('departments');
    }
};
