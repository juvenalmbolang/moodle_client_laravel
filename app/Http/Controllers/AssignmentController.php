<?php

namespace App\Http\Controllers;

use App\Models\Module;
use App\Models\Assignment;
use App\Models\AssignmentFile;
use App\Models\Grade;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AssignmentController extends Controller
{
    public function index()
    {
        // Récupérer les modules de type 'assign' pour la compatibilité
        $modules = Module::where('modname', 'assign')->get();
        
        // Récupérer les vrais assignments avec leurs relations
        $assignments = Assignment::with(['module', 'course'])->get();
        
        // Charger les soumissions avec leurs relations
        $query = \App\Models\Submission::with(['assignment', 'user', 'grade'])
            ->orderBy('submitted_at', 'desc');
        
        // Si l'utilisateur n'est pas enseignant, ne montrer que ses propres soumissions
        if (!Auth::user()->hasRole('ROLE_TEACHER')) {
            $query->where('user_id', Auth::id());
        }
        
        $allSubmissions = $query->get();
        
        // Filtrer pour ne garder qu'une seule soumission par utilisateur/devoir
        // Priorité : soumission notée > soumission la plus récente
        $submissions = $allSubmissions->groupBy(function ($submission) {
            return $submission->user_id . '-' . $submission->assignment_id;
        })->map(function ($group) {
            // Chercher d'abord une soumission notée
            $graded = $group->first(function ($sub) {
                return $sub->grade !== null;
            });
            // Si une soumission notée existe, la retourner, sinon retourner la plus récente
            return $graded ?? $group->first();
        })->values();
        
        return view('assignments.index', compact('modules', 'assignments', 'submissions'));
    }

    public function show(Module $module)
    {
        // Fix: Load 'section.course' because Module belongs to Section, which belongs to Course.
        // Also load 'assignments' to find the related assignment content.
        $module->load(['section.course', 'assignments']);

        // Retrieve the assignment related to this module.
        // Since Module has 'assignments' (hasMany), we take the first one.
        // If strict specific logic determines which one, we'd apply it here.
        $assignment = $module->assignments->first();

        // Fallback: If no assignment relation, use module data itself (legacy/migration support)
        if (!$assignment) {
             $assignment = $module;
        }

        // Récupérer la soumission de l'utilisateur connecté
        $submission = null;
        // Check if we have a valid Assignment model instance (it has an ID)
        if (Auth::check() && $assignment instanceof \App\Models\Assignment) {
             // Récupérer toutes les soumissions de l'utilisateur pour ce devoir
             $submissions = \App\Models\Submission::where('assignment_id', $assignment->id)
                 ->where('user_id', Auth::id())
                 ->with('grade')
                 ->orderBy('submitted_at', 'desc')
                 ->get();
             
             // Prendre la soumission notée si elle existe, sinon la plus récente
             $submission = $submissions->first(function ($sub) {
                 return $sub->grade !== null;
             }) ?? $submissions->first();
        }

        return view('assignments.show', compact('module', 'assignment', 'submission'));
    }

    public function createGrade(Request $request, Module $module)
    {
        $validated = $request->validate([
            'grade' => 'required|integer|min:0|max:100',
            'comment' => 'nullable|string',
            'submission_id' => 'required|exists:submissions,id',
        ]);

        $validated['teacher_id'] = Auth::id();

        Grade::create($validated);

        return redirect()->route('assignments.show', $module)
            ->with('success', 'Note attribuée avec succès.');
    }

    public function composeTest(Request $request, Module $module)
    {
        $validated = $request->validate([
            'selected_files' => 'required|array',
            'selected_files.*' => 'exists:assignment_files,id',
            'instructions' => 'required|string',
        ]);

        // Logique pour composer l'épreuve
        // ...

        return redirect()->route('assignments.show', $module)
            ->with('success', 'Épreuve composée avec succès.');
    }
        public function submissions($moduleId)
    {
        // Just find the module and display the submissions page
        $module = Module::findOrFail($moduleId);
        
        // Return the view with the module data
        return view('assignment-submissions', compact('module'));
    }
}