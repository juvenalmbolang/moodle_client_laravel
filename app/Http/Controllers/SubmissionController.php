<?php

namespace App\Http\Controllers;

use App\Models\Submission;
use App\Models\Assignment;
use App\Models\Grade;
use App\Models\Module;
use App\Services\MoodleSubmissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class SubmissionController extends Controller
{
    protected $submissionService;

    public function __construct(MoodleSubmissionService $submissionService)
    {
        $this->submissionService = $submissionService;
    }

    public function index($moduleId)
    {
        $module = Module::findOrFail($moduleId);
        $assignment = $module->assignment;
        
        if (!$assignment) {
            return redirect()->back()->with('error', 'No assignment found for this module');
        }

        // Synchroniser avec Moodle
        $submissions = $this->submissionService->getSubmissions($assignment->moodle_id);
        
        return view('assignment-submissions', [
            'module' => $module,
            'submissions' => $submissions,
            'assignment' => $assignment
        ]);
    }

    public function show(\App\Models\Submission $submission)
    {
        // Charge les relations nécessaires pour l'affichage de la soumission
        $submission->load(['user', 'assignment.module', 'grade']);
        return view('submissions.show', compact('submission'));
    }

    // public function show(Submission $submission)
    // {
    //     $submissionQuestions = SubmissionQuestion::where('submission_id', $submission->id)->get();
    //     return view('submissions.show', compact('submission', 'submissionQuestions'));
    // }

    public function store(Request $request, $moduleId)
    {
        $module = Module::findOrFail($moduleId);
        // Correct relations retrieval: module hasMany assignments
        $assignment = $module->assignments->first();
        
        // Fallback: If no related assignment found, but we are submitting to a context that implies one.
        // This handles cases where data might be on the module itself during migration.
        // However, we need a valid 'assignment_id' for the submissions table.
        // For now, if no assignment relation exists, we'll try to find an assignment by other means or fail gracefully.
        
        if (!$assignment) {
             // Fallback logic specific to your architecture:
             // If assignment details are on the module, maybe there's a phantom assignment or we use module_id as assignment_id (dangerous if types differ).
             // Better: Create a stub assignment or redirect with error.
             
             // Check if an assignment exists with this module_id but relation broke
             $assignment = Assignment::where('module_id', $module->id)->first();
             
             if (!$assignment) {
                return redirect()->back()->with('error', "Impossible de trouver le devoir associé à ce module.");
             }
        }
        
        $request->validate([
            'content' => 'required_without:file|string',
            'file' => 'required_without:content|file|mimes:pdf,txt|max:5120'
        ]);

        $filePath = null;
        if ($request->hasFile('file')) {
            $filePath = $request->file('file')->store('submissions');
        }

        // Créer la soumission locale
        $submission = Submission::create([
            'assignment_id' => $assignment->id,
            'user_id' => Auth::id(),
            'content' => $request->content,
            'file_path' => $filePath,
            'status' => 'submitted',
            'submitted_at' => now()
        ]);

        // NOTE: La synchronisation vers Moodle est désactivée car l'API Moodle 
        // soumet toujours au nom de l'utilisateur du token API, pas de l'utilisateur connecté.
        // Les soumissions faites dans Laravel restent locales.
        // Les enseignants peuvent noter directement dans Laravel.
        
        Log::info("Soumission créée localement: ID={$submission->id}, User={$submission->user_id}, Assignment={$assignment->id}");

        return redirect()->back()->with('success', 'Devoir soumis avec succès ! Un enseignant pourra bientôt évaluer votre travail.');
    }

    public function grade(Request $request, Submission $submission)
    {
        if (!Auth::user() || !Auth::user()->role === 'ROLE_TEACHER') {
            return redirect()->back()->with('error', 'Unauthorized action');
        }

        $request->validate([
            'grade' => 'required|numeric|min:0|max:20',
            'feedback' => 'nullable|string'
        ]);

        // Sauvegarder localement
        Grade::updateOrCreate(
            ['submission_id' => $submission->id],
            [
                'grade' => $request->grade,
                'comment' => $request->feedback,
                'teacher_id' => Auth::id()
            ]
        );

        $submission->update(['status' => 'graded']);

        // Synchroniser avec Moodle
        $moodleAssignmentId = $submission->assignment->moodle_id;
        $moodleUserId = $submission->user->moodle_id;
        
        $success = $this->submissionService->saveGrade(
            $moodleAssignmentId,
            $moodleUserId,
            $request->grade * 5, // Convertir sur 100
            $request->feedback
        );

        if ($success) {
            return redirect()->back()->with('success', 'Grade saved successfully');
        }

        return redirect()->back()->with('error', 'Grade saved locally but failed to sync with Moodle');
    }
}