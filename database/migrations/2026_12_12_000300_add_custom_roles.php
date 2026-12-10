<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Schools add their own roles (is_custom, with a label) and change what built-in ones can do (customised: kept by sync-roles).
        Schema::table('roles', function (Blueprint $table) {
            $table->string('label', 60)->nullable();
            $table->boolean('is_custom')->default(false);
            $table->boolean('customised')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['label', 'is_custom', 'customised']));
    }
};
