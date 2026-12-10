<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('safeguarding_flags', function (Blueprint $table) {
            $table->string('detail', 400)->nullable()->after('category'); // e.g. the pupil's reason for reporting an answer
        });
    }

    public function down(): void
    {
        Schema::table('safeguarding_flags', function (Blueprint $table) {
            $table->dropColumn('detail');
        });
    }
};
