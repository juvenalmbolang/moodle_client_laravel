<?php

use Illuminate\Support\Facades\Http;

use App\Http\Controllers\AboutController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\SubmissionQuestionController;

use App\Http\Controllers\SynchronisationController;
use App\Models\Category;
use App\Models\Course;
use App\Models\Assignment;

use App\Http\Controllers\WelcomeController;


// Welcome route (accessible sans authentification)
Route::get('/', [WelcomeController::class, 'index'])->name('home');


// Group of routes requiring authentication
Route::middleware('auth')->group(function () {
    // Dashboard
    Route::get('/dashboard', function (\Illuminate\Http\Request $request) {
        $courses = Course::all();
        $categories = Category::all();

        // Initialiser la requête pour les assignments
        $query = Assignment::query();

        // 1. Filtrer par échéance (timeline-filter)
        $filter = $request->input('filter', 'all'); // 'all' par défaut
        switch ($filter) {
            case 'overdue':
                $query->where('duedate', '<', now());
                break;
            case '7d':
                $query->where('duedate', '>=', now())
                      ->where('duedate', '<=', now()->addDays(7));
                break;
            case '30d':
                $query->where('duedate', '>=', now())
                      ->where('duedate', '<=', now()->addDays(30));
                break;
            case 'all':
            default:
                // Par défaut: à venir (ou tous ? le user demandait "5 prochaines" avant)
                // Si 'all', on prend tout ce qui vient ? ou tout court ?
                // "Toutes" dans le select -> suggère tout.
                // Modifions pour afficher tout ce qui arrive, ou historique récent ?
                // Gardons la logique "À venir" par défaut si 'all', mais incluons le passé si on veut.
                // Pour "Toutes", affichons les 10 prochaines + les retards non soumis si possible.
                // Simplifions: >= now() pour le défaut 5 next. Mais si filtre=all, on peut vouloir voir plus.
                // On va dire: >= now() sauf si spécifié autrement.
                $query->where('duedate', '>=', now());
                break;
        }

        // 2. Trier (timeline-sort)
        $sort = $request->input('sort', 'dates'); // 'dates' par défaut
        switch ($sort) {
            case 'courses':
                // Idéalement faire un join, mais on va faire simple :
                $query->orderBy('course_id'); 
                break;
            case 'dates':
            default:
                $query->orderBy('duedate', 'asc');
                break;
        }

        // Limit to 5 results for the timeline view as requested initially, unless filtered specifically?
        // Le user a dit "Récupérer les 5 prochaines".
        $assignments = $query->take(5)->get();

        return view('dashboard', compact('courses', 'categories', 'assignments'));
    })->middleware(['verified'])->name('dashboard');

    // Profile management
    Route::prefix('profile')->group(function () {
        Route::get('/', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/', [ProfileController::class, 'update'])->name('profile.update');
        Route::delete('/', [ProfileController::class, 'destroy'])->name('profile.destroy');
    });

    // Administration (requires ROLE_ADMIN)
    Route::prefix('admin')->middleware('role:ROLE_ADMIN')->group(function () {
        Route::get('/create-user', [AdminController::class, 'create'])->name('admin.create');
        Route::post('/create-user', [AdminController::class, 'store'])->name('admin.store');
    });

    // Assignments
    Route::get('assignments', [AssignmentController::class, 'index'])->name('assignments.index');
    //Route::resource('assignments', AssignmentController::class);
    Route::post('/assignments/{assignment}/toggle-publish', [AssignmentController::class, 'togglePublish'])
    ->name('assignments.togglePublish');
    // Routes pour les questions d'un assignment
    Route::get('assignments/{assignment}/questions/edit', [AssignmentController::class, 'editQuestions'])->name('assignments.questions.edit');
    Route::put('assignments/{assignment}/questions/update', [AssignmentController::class, 'updateQuestions'])->name('assignments.questions.update');

    // Courses
    Route::resource('courses', CourseController::class);

    // Modules
    Route::get('/modules/download/{module}', [ModuleController::class, 'download'])->name('modules.download');
    Route::post('/synchronisation', [SynchronisationController::class, 'synchronize'])->name('synchronisation');
    Route::get('/synchronisation/progress/{jobId}', [SynchronisationController::class, 'progress'])->name('synchronisation.progress');
    //Route::get('/modules/create', [ModuleController::class, 'create'])->name('modules.create');
    //Route::post('/modules', [ModuleController::class, 'store'])->name('modules.store');

    //Sections (nested under courses)
    Route::prefix('/courses/{course}')->group(function () {
        Route::get('/sections', [SectionController::class, 'index'])->name('sections.index'); // List all sections of a course
        Route::get('/sections/create', [SectionController::class, 'create'])->name('sections.create'); // Form to create a section
        Route::post('/sections', [SectionController::class, 'store'])->name('sections.store'); // Store a new section
        Route::get('/sections/{section}', [SectionController::class, 'show'])->name('sections.show'); // Show a specific section
        Route::get('/sections/{section}/edit', [SectionController::class, 'edit'])->name('sections.edit'); // Form to edit a section
        Route::patch('/sections/{section}', [SectionController::class, 'update'])->name('sections.update'); // Update a section
        Route::delete('/sections/{section}', [SectionController::class, 'destroy'])->name('sections.destroy'); // Delete a section
    });

    Route::get('/sections/create_for_teacher/{course_id}', [SectionController::class, 'create_for_teacher'])->name('teachers.sections.create');
    Route::post('/sections/store_for_teacher/', [SectionController::class, 'store_for_teacher'])->name('teachers.sections.store');

    // questions d'une soumission
    // Routes pour les soumissions
    Route::resource('submissions', SubmissionController::class);

    // Routes pour les questions de soumission
    Route::post('submissions/{submission}/questions', [SubmissionQuestionController::class, 'store'])->name('submissions.questions.store');
    // Grades
    Route::resource('grades', GradeController::class);
    Route::post('/submissions/{submission}/grade', [SubmissionController::class, 'grade'])->name('submissions.grade');

    // Users
    Route::resource('users', UserController::class);

    //Categories
    Route::resource('categories', CategoryController::class);

    // Route pour obtenir les cours d'une catégorie
    Route::get('categories/{id}/courses', [CategoryController::class, 'getCourses']);

    // Routes pour les administrateurs
    Route::middleware(['auth', 'role:ROLE_ADMIN'])->group(function () {
        Route::get('/admin/users', [AdminController::class, 'index'])->name('admin.users.index');
        Route::get('/admin/users/create', [AdminController::class, 'create'])->name('admin.users.create');
        Route::post('/admin/users', [AdminController::class, 'store'])->name('admin.users.store');
        Route::get('/admin/users/{user}/edit', [AdminController::class, 'edit'])->name('admin.users.edit');
        Route::put('/admin/users/{user}', [AdminController::class, 'update'])->name('admin.users.update');
        Route::delete('/admin/users/{user}', [AdminController::class, 'destroy'])->name('admin.users.destroy');
    });

    // Routes pour les questions
    Route::resource('/questions', QuestionController::class);

    // Events
    Route::get('/events', [EventController::class, 'index'])->name('events.index');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::delete('/events/{id}', [EventController::class, 'destroy'])->name('events.destroy');;

    // Contact
    Route::get('/contact', [ContactController::class, 'index'])->name('contact.index');
    Route::post('/contact', [ContactController::class, 'send'])->name('contact.send');
});
    Route::resource('modules', ModuleController::class);

// About
Route::view('/about', 'about')->name('about');

// Route::middleware(['auth', 'role:ROLE_STUDENT'])->group(function () {
//     Route::get('assignments/{assignment}/compose', [AssignmentController::class, 'compose'])
//         ->name('assignments.compose');
//     Route::post('assignments/{assignment}/submit', [AssignmentController::class, 'submit'])
//         ->name('assignments.submit');
// });

Route::get('/download/module/{module}', [ModuleController::class, 'download'])
     ->name('module.download');


     /// ////////////// Assignments Routes for Students
// Remplacement de la resource par une route explicite pour matcher le paramètre {module} du contrôleur
Route::get('assignments/{module}', [AssignmentController::class, 'show'])->name('assignments.show');

Route::post('assignments/{module}/compose', [AssignmentController::class, 'composeTest'])
    ->name('assignments.compose');
Route::post('assignments/{module}/grades', [AssignmentController::class, 'createGrade'])
    ->name('grades.create');

// Fix: Ajout de la route de soumission pour les élèves
// Utilisation de {moduleId} pour correspondre à la signature de SubmissionController::store($request, $moduleId)
Route::post('assignments/{moduleId}/submit', [SubmissionController::class, 'store'])
    ->name('assignments.submit_work');

Route::get('/assignments/{module}/submissions', [AssignmentController::class, 'submissions'])
    ->name('assignments.submissions');

Route::get('/test-moodle', function() {
    $token = env('MOODLE_API_TOKEN');
    $url = env('MOODLE_API_URL');
    
    try {
        $response = Http::get($url, [
            'wstoken' => $token,
            'wsfunction' => 'core_webservice_get_site_info',
            'moodlewsrestformat' => 'json'
        ]);
        
        return $response->json();
    } catch (\Exception $e) {
        return ['error' => $e->getMessage()];
    }
});

// Include authentication routes
require __DIR__.'/auth.php';