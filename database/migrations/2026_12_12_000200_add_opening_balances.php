<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money owed from before the school used FigureEdu, waiting for the student's next invoice.
        Schema::table('students', function (Blueprint $table) {
            $table->unsignedBigInteger('opening_balance_kobo')->default(0);
            $table->string('opening_balance_note', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn(['opening_balance_kobo', 'opening_balance_note']));
    }
};
