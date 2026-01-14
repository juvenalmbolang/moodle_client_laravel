<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            // Ajout du moodle_id pour identifier les devoirs Moodle
            $table->unsignedBigInteger('moodle_id')->nullable()->unique()->after('id');
            
            // Ajout du course_id pour lien direct au cours
            $table->foreignId('course_id')->nullable()->after('module_id')->constrained()->onDelete('cascade');
            
            // CMID (Course Module ID) pour lier au module Moodle
            $table->unsignedBigInteger('cmid')->nullable()->after('moodle_id');
            
            // Champs supplémentaires pour stocker les données Moodle
            $table->text('intro')->nullable()->after('name');
            $table->text('activity')->nullable()->after('intro');
            $table->timestamp('allowsubmissionsfromdate')->nullable()->after('duedate');
            $table->timestamp('cutoffdate')->nullable()->after('allowsubmissionsfromdate');
            $table->timestamp('gradingduedate')->nullable()->after('cutoffdate');
            $table->integer('maxattempts')->default(1)->after('gradingduedate');
            $table->integer('grade')->default(100)->after('maxattempts');
            
            // Rendre module_id nullable car on peut avoir des assignments sans module local
            $table->unsignedBigInteger('module_id')->nullable()->change();
            
            // Rendre duedate nullable
            $table->timestamp('duedate')->nullable()->change();
            
            // Rendre attemptnumber nullable avec une valeur par défaut
            $table->integer('attemptnumber')->nullable()->default(0)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropForeign(['course_id']);
            $table->dropColumn([
                'moodle_id',
                'cmid',
                'course_id',
                'intro',
                'activity',
                'allowsubmissionsfromdate',
                'cutoffdate',
                'gradingduedate',
                'maxattempts',
                'grade',
            ]);
        });
    }
};
