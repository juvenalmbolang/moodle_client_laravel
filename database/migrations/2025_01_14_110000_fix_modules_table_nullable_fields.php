<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Correction des champs obligatoires qui bloquaient la synchronisation
     */
    public function up(): void
    {
        Schema::table('modules', function (Blueprint $table) {
            // Rendre ces champs nullable pour éviter les erreurs lors de l'insertion
            $table->string('modplural')->nullable()->default(null)->change();
            $table->boolean('downloadcontent')->nullable()->default(true)->change();
            $table->string('file_path')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('modules', function (Blueprint $table) {
            $table->string('modplural')->nullable(false)->change();
            $table->boolean('downloadcontent')->nullable(false)->change();
            $table->string('file_path')->nullable(false)->change();
        });
    }
};
