<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The standard stage a class stands for (e.g. "JSS 1"), whatever the school calls it. */
    public function up(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->string('standard_key', 20)->nullable()->after('name');
        });

        $keys = ['Creche', 'Pre-Nursery', 'Nursery 1', 'Nursery 2', 'Primary 1', 'Primary 2', 'Primary 3', 'Primary 4',
            'Primary 5', 'Primary 6', 'JSS 1', 'JSS 2', 'JSS 3', 'SSS 1', 'SSS 2', 'SSS 3'];
        DB::table('school_classes')->whereIn('name', $keys)->update(['standard_key' => DB::raw('name')]);
    }

    public function down(): void
    {
        Schema::table('school_classes', fn (Blueprint $table) => $table->dropColumn('standard_key'));
    }
};
