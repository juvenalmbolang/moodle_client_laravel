<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Assignment extends Model
{
    protected $fillable = [
        'moodle_id',        // ID de l'assignment dans Moodle
        'cmid',             // Course Module ID dans Moodle
        'name',
        'intro',            // Description de l'assignment
        'activity',         // Instructions d'activité
        'duedate',
        'allowsubmissionsfromdate',
        'cutoffdate',
        'gradingduedate',
        'maxattempts',
        'grade',
        'attemptnumber',
        'module_id',
        'course_id',        // Lien direct vers le cours
        'question_ids',
        'published',
        'created_by',
    ];

    protected $casts = [
        'duedate' => 'datetime',
        'allowsubmissionsfromdate' => 'datetime',
        'cutoffdate' => 'datetime',
        'gradingduedate' => 'datetime',
        'question_ids' => 'array',
        'published' => 'boolean',
    ];
    
    /**
     * Relation avec les questions
     */
    public function questions()
    {
        return $this->belongsToMany(Question::class);
    }

    /**
     * Relation avec le module
     */
    public function module()
    {
        return $this->belongsTo(Module::class);
    }

    /**
     * Relation avec le cours
     */
    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Relation avec les soumissions
     */
    public function submissions()
    {
        return $this->hasMany(Submission::class);
    }

    /**
     * Scope pour récupérer uniquement les devoirs synchronisés depuis Moodle
     */
    public function scopeFromMoodle($query)
    {
        return $query->whereNotNull('moodle_id');
    }

    /**
     * Scope pour récupérer les devoirs d'un cours spécifique via moodle_id
     */
    public function scopeForMoodleCourse($query, int $moodleCourseId)
    {
        return $query->whereHas('course', function ($q) use ($moodleCourseId) {
            $q->where('moodle_id', $moodleCourseId);
        });
    }
}
