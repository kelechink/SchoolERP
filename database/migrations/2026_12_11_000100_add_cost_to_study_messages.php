<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What each answer cost, in kobo, so schools can cap AI spending per child and per month.
        Schema::table('study_messages', fn (Blueprint $table) => $table->unsignedInteger('cost_kobo')->default(0)->after('output_tokens'));
    }

    public function down(): void
    {
        Schema::table('study_messages', fn (Blueprint $table) => $table->dropColumn('cost_kobo'));
    }
};
