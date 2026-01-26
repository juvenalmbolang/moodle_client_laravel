<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Services\MoodleCourseService;
use App\Services\MoodleCategoryService;
use App\Services\MoodleUserService;
use App\Services\MoodleSectionService;
use App\Services\MoodleModuleService;
use App\Services\MoodleAssignmentService;
use App\Services\MoodleGradeService;
use App\Models\Category;
use App\Models\Course;
use App\Models\Section;
use App\Models\Module;
use App\Models\Assignment;
use App\Models\Submission;
use App\Models\Grade;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class SynchronizeMoodleData implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $jobId;

    /**
     * Create a new job instance.
     */
    public function __construct($jobId)
    {
        $this->jobId = $jobId;
    }

    /**
     * Execute the job.
     */
    public function handle(
        MoodleCourseService $moodleCourseService,
        MoodleCategoryService $moodleCategoryService,
        MoodleUserService $moodleUserService,
        MoodleSectionService $moodleSectionService,
        MoodleModuleService $moodleModuleService,
        MoodleAssignmentService $moodleAssignmentService,
        MoodleGradeService $moodleGradeService
    ): void
    {
        $this->updateProgress(0, 'Démarrage de la synchronisation...');

        try {
            // 1. Vérifier la disponibilité
            if (!$moodleCourseService->isServerAvailable()) {
                throw new \Exception('Le serveur Moodle n\'est pas disponible.');
            }

            // 2. Catégories
            $this->updateProgress(10, 'Synchronisation des catégories...');
            $this->syncCategories($moodleCategoryService);

            // 3. Cours
            $this->updateProgress(30, 'Synchronisation des cours...');
            $this->syncCourses($moodleCourseService, $moodleSectionService, $moodleModuleService, $moodleAssignmentService);

            // 4. Utilisateurs
            $this->updateProgress(70, 'Synchronisation des utilisateurs...');
            $this->syncUsers($moodleUserService);

            // 5. Notes des devoirs
            $this->updateProgress(85, 'Synchronisation des notes...');
            $this->syncGrades($moodleGradeService);

            $this->updateProgress(100, 'Synchronisation terminée !');

        } catch (\Exception $e) {
            Log::error("Erreur de synchronisation (Job {$this->jobId}): " . $e->getMessage());
            $this->updateProgress(-1, 'Erreur: ' . $e->getMessage());
            $this->fail($e);
        }
    }

    protected function updateProgress($percentage, $message)
    {
        Cache::put("sync_progress_{$this->jobId}", [
            'progress' => $percentage,
            'message' => $message,
            'status' => $percentage === 100 ? 'completed' : ($percentage === -1 ? 'failed' : 'running')
        ], 600); // 10 minutes TTL
    }

    protected function syncCategories($service)
    {
        $moodleCategories = $service->getToutesCategories();
        
        if (!is_array($moodleCategories) || (count($moodleCategories) === 1 && isset($moodleCategories[0]['errorcode']))) {
            Log::warning('Les catégories ne peuvent pas être récupérées de Moodle');
            return;
        }

        $moodleCategoryIds = array_column($moodleCategories, 'id');
        
        foreach ($moodleCategories as $moodleCategory) {
            $existingCategory = Category::where('moodle_id', $moodleCategory['id'])->first();

            if ($existingCategory) {
                $existingCategory->update(['name' => $moodleCategory['name']]);
            } else {
                $existingCategoryByName = Category::where('moodle_id', null)
                    ->where('name', $moodleCategory['name'])
                    ->first();

                if ($existingCategoryByName) {
                    $existingCategoryByName->update(['moodle_id' => $moodleCategory['id']]);
                } else {
                    Category::create([
                        'moodle_id' => $moodleCategory['id'],
                        'name' => $moodleCategory['name'],
                    ]);
                }
            }
        }
        
        // Nettoyage des orphelins
        Category::whereNotNull('moodle_id')->whereNotIn('moodle_id', $moodleCategoryIds)->delete();
    }

    protected function syncCourses($courseService, $sectionService, $moduleService, $assignmentService)
    {
        $moodleCourses = $courseService->getAllCourses();
        if (empty($moodleCourses)) return;

        $moodleCourseIds = array_column($moodleCourses, 'id');
        
        $totalCourses = count($moodleCourses) - 1; // Exclure le site root
        $processed = 0;

        // Skip first element if it is site root (usually id 1)
        foreach (array_slice($moodleCourses, 1) as $moodleCourse) {
            $processed++;
            // Update progress intermediate
            $this->updateProgress(30 + (int)(($processed / $totalCourses) * 40), "Synchronisation du cours: " . ($moodleCourse['fullname'] ?? 'Inconnu'));

            $categoryId = null;
            if (isset($moodleCourse['categoryid']) && $moodleCourse['categoryid'] > 0) {
                $categoryId = Category::where('moodle_id', $moodleCourse['categoryid'])->value('id');
            }

            $existingCourse = Course::where('moodle_id', $moodleCourse['id'])->first();
            
            $courseData = [
                'fullname' => $moodleCourse['fullname'] ?? 'Unknown Course',
                'shortname' => $moodleCourse['shortname'] ?? 'unknown',
                'summary' => $moodleCourse['summary'] ?? '',
                'numsections' => $moodleCourse['numsections'] ?? 0,
                'startdate' => ($moodleCourse['startdate'] ?? 0) == 0 ? null : Carbon::createFromTimestamp($moodleCourse['startdate']),
                'enddate' => ($moodleCourse['enddate'] ?? 0) == 0 ? null : Carbon::createFromTimestamp($moodleCourse['enddate']),
                'teacher_id' => $moodleCourse['teacher_id'] ?? null,
                'category_id' => $categoryId,
                'image' => $moodleCourse['image'] ?? null,
            ];

            if ($existingCourse) {
                $existingCourse->update($courseData);
            } else {
                // Try find by name
                $existingCourseByName = Course::where('moodle_id', null)
                    ->where('fullname', $moodleCourse['fullname'] ?? 'Unknown Course')
                    ->first();
                
                if ($existingCourseByName) {
                    $existingCourseByName->update(array_merge($courseData, ['moodle_id' => $moodleCourse['id']]));
                    $existingCourse = $existingCourseByName;
                } else {
                    $existingCourse = Course::create(array_merge($courseData, ['moodle_id' => $moodleCourse['id']]));
                }
            }

            // Synchroniser le contenu du cours (Sections, Modules, Devoirs)
            if ($existingCourse) {
                try {
                    $this->syncContent($existingCourse, $sectionService, $moduleService, $assignmentService);
                } catch (\Exception $e) {
                    Log::error("Erreur lors de la synchronisation du contenu du cours {$existingCourse->id}: " . $e->getMessage());
                }
            }
        }
        
        Course::whereNotNull('moodle_id')->whereNotIn('moodle_id', $moodleCourseIds)->delete();
    }

    protected function syncContent(Course $course, $sectionService, $moduleService, $assignmentService)
    {
        Log::info("Synchronisation du contenu pour le cours: {$course->id} (Moodle: {$course->moodle_id})");
        
        $sectionsData = $sectionService->listerSectionsCours($course->moodle_id);
        
        if (empty($sectionsData)) {
            Log::warning("Aucune section trouvée pour le cours {$course->moodle_id}");
            return;
        }

        // Optimisation : Récupérer tous les devoirs du cours en une seule requête
        $courseAssignments = [];
        try {
            // Utilisation de la méthode correcte du service
            // getAssignmentsByCourseId retourne déjà le tableau d'assignments propre
            $assignmentsList = $assignmentService->getAssignmentsByCourseId($course->moodle_id);
            
            foreach ($assignmentsList as $assign) {
                $courseAssignments[$assign['id']] = $assign;
            }
            
            Log::info("Récupéré " . count($courseAssignments) . " devoirs pour le cours {$course->id}");
        } catch (\Exception $e) {
            Log::error("Problème lors de la récupération des assignments pour le cours {$course->id}: " . $e->getMessage());
        }

        foreach ($sectionsData as $sectionData) {
            // 1. Sauvegarde Section
            $section = Section::updateOrCreate(
                ['moodle_id' => $sectionData['id']],
                [
                    'course_id' => $course->id,
                    'name' => $sectionData['name'] ?? 'Section sans nom',
                    'summary' => $sectionData['summary'] ?? '',
                    'sequence' => $sectionData['section'] ?? 0,
                    'is_visible' => $sectionData['visible'] ?? 1
                ]
            );

            // 2. Modules
            if (!empty($sectionData['modules'])) {
                foreach ($sectionData['modules'] as $moduleData) {
                    $module = Module::updateOrCreate(
                        ['moodle_id' => $moduleData['id']],
                        [
                            'course_id' => $course->id,
                            'section_id' => $section->id,
                            'name' => $moduleData['name'],
                            'modname' => $moduleData['modname'],
                            'instance_id' => $moduleData['instance'],
                            'url' => $moduleData['url'] ?? null,
                        ]
                    );

                    // 3. Devoirs (Assignments)
                    if ($moduleData['modname'] === 'assign') {
                        // Utilisation des données pré-chargées
                        $assignmentDetail = $courseAssignments[$moduleData['instance']] ?? null;

                        if ($assignmentDetail) {
                            Assignment::updateOrCreate(
                                ['moodle_id' => $assignmentDetail['id']],
                                [
                                    'course_id' => $course->id,
                                    'module_id' => $module->id,
                                    'name' => $assignmentDetail['name'],
                                    'intro' => $assignmentDetail['intro'] ?? '',
                                    'duedate' => isset($assignmentDetail['duedate']) ? Carbon::createFromTimestamp($assignmentDetail['duedate']) : null,
                                    'allowsubmissionsfromdate' => isset($assignmentDetail['allowsubmissionsfromdate']) ? Carbon::createFromTimestamp($assignmentDetail['allowsubmissionsfromdate']) : null,
                                ]
                            );
                        }
                    }
                }
            }
        }
    }

    protected function syncUsers($service)
    {
        $data = $service->getUsers();
        
        Log::info("syncUsers: Réponse API reçue", ['hasUsers' => isset($data['users']), 'count' => isset($data['users']) ? count($data['users']) : 0]);
        
        if (!isset($data['users']) || !is_array($data['users'])) {
            Log::warning("syncUsers: Aucun utilisateur retourné par Moodle");
            return;
        }
        
        $moodleUsers = $data['users'];

        foreach ($moodleUsers as $moodleUser) {
            Log::info("syncUsers: Traitement utilisateur Moodle", [
                'moodle_id' => $moodleUser['id'],
                'email' => $moodleUser['email'],
                'fullname' => $moodleUser['fullname']
            ]);
            
            $userData = [
                'name' => $moodleUser['fullname'],
                'email' => $moodleUser['email'],
                'profile_picture' => $moodleUser['profileimageurl'] ?? null,
            ];

            $existingUser = User::where('moodle_id', $moodleUser['id'])->first();

            if ($existingUser) {
                $existingUser->update(array_merge($userData, [
                    'password' => bcrypt('password'),
                ]));
                Log::info("syncUsers: Utilisateur mis à jour (moodle_id existant)", ['user_id' => $existingUser->id]);
            } else {
                $existingUserByEmail = User::where('moodle_id', null)
                    ->where('email', $moodleUser['email'])
                    ->first();

                if ($existingUserByEmail) {
                    $existingUserByEmail->update(array_merge($userData, [
                        'moodle_id' => $moodleUser['id'],
                        'password' => bcrypt('defaultpassword'),
                    ]));
                    Log::info("syncUsers: Utilisateur lié par email", ['user_id' => $existingUserByEmail->id, 'moodle_id' => $moodleUser['id']]);
                } else {
                    $newUser = User::create(array_merge($userData, [
                        'moodle_id' => $moodleUser['id'],
                        'password' => bcrypt('defaultpassword'),
                    ]));
                    Log::info("syncUsers: Nouvel utilisateur créé", ['user_id' => $newUser->id, 'moodle_id' => $moodleUser['id']]);
                }
            }
        }
    }

    /**
     * Synchroniser les notes depuis Moodle
     */
    protected function syncGrades(MoodleGradeService $gradeService)
    {
        Log::info("syncGrades: Démarrage de la synchronisation des notes");

        // Récupérer tous les devoirs qui ont un moodle_id
        $assignments = Assignment::whereNotNull('moodle_id')->get();
        
        if ($assignments->isEmpty()) {
            Log::info("syncGrades: Aucun devoir avec moodle_id trouvé");
            return;
        }

        // Grouper les devoirs par lots de 10 pour éviter des requêtes trop longues
        $chunks = $assignments->pluck('moodle_id')->chunk(10);
        
        foreach ($chunks as $assignmentIds) {
            try {
                // Récupérer les notes depuis Moodle
                $gradesData = $gradeService->getAssignmentGrades($assignmentIds->toArray());
                
                if (empty($gradesData)) {
                    continue;
                }

                foreach ($gradesData as $assignmentGrades) {
                    $moodleAssignmentId = $assignmentGrades['assignmentid'];
                    $grades = $assignmentGrades['grades'] ?? [];
                    
                    // Trouver le devoir Laravel correspondant
                    $assignment = Assignment::where('moodle_id', $moodleAssignmentId)->first();
                    if (!$assignment) {
                        continue;
                    }

                    foreach ($grades as $gradeData) {
                        $moodleUserId = $gradeData['userid'];
                        $gradeValue = $gradeData['grade'] ?? null;
                        $graderId = $gradeData['grader'] ?? null;
                        $feedback = '';
                        
                        // Extraire le feedback si disponible
                        if (isset($gradeData['feedbackplugins'])) {
                            foreach ($gradeData['feedbackplugins'] as $plugin) {
                                if ($plugin['type'] === 'comments' && !empty($plugin['fileareas'])) {
                                    // Le feedback peut être dans editorfields
                                    if (isset($plugin['editorfields'])) {
                                        foreach ($plugin['editorfields'] as $field) {
                                            if ($field['name'] === 'comments') {
                                                $feedback = strip_tags($field['text'] ?? '');
                                            }
                                        }
                                    }
                                }
                            }
                        }
                        
                        // Trouver l'utilisateur Laravel correspondant
                        $user = User::where('moodle_id', $moodleUserId)->first();
                        if (!$user) {
                            Log::warning("syncGrades: Utilisateur Moodle $moodleUserId non trouvé dans Laravel");
                            continue;
                        }

                        // Trouver ou créer la soumission correspondante
                        $submission = Submission::where('assignment_id', $assignment->id)
                            ->where('user_id', $user->id)
                            ->first();
                        
                        if (!$submission) {
                            // Créer une soumission placeholder si elle n'existe pas
                            // (cas où la soumission a été faite directement dans Moodle)
                            $submission = Submission::create([
                                'assignment_id' => $assignment->id,
                                'user_id' => $user->id,
                                'status' => 'submitted',
                                'content' => '(Soumission depuis Moodle)',
                                'submitted_at' => now(),
                            ]);
                            Log::info("syncGrades: Soumission créée pour user {$user->id}, assignment {$assignment->id}");
                        }

                        // Si pas de note, continuer
                        if ($gradeValue === null || $gradeValue === '-1.00000' || $gradeValue === '-1') {
                            continue;
                        }

                        // Trouver l'enseignant (grader) si disponible
                        $teacherId = null;
                        if ($graderId) {
                            $teacher = User::where('moodle_id', $graderId)->first();
                            $teacherId = $teacher ? $teacher->id : null;
                        }
                        
                        // Si pas de teacher_id, utiliser un admin par défaut
                        if (!$teacherId) {
                            $teacherId = User::first()->id; // Premier utilisateur comme fallback
                        }

                        // Mettre à jour ou créer la note
                        Grade::updateOrCreate(
                            ['submission_id' => $submission->id],
                            [
                                'grade' => (int) round(floatval($gradeValue)),
                                'comment' => $feedback ?: null,
                                'teacher_id' => $teacherId,
                            ]
                        );

                        Log::info("syncGrades: Note synchronisée", [
                            'submission_id' => $submission->id,
                            'grade' => $gradeValue,
                            'user' => $user->email
                        ]);
                    }
                }
            } catch (\Exception $e) {
                Log::error("syncGrades: Erreur lors de la synchronisation des notes: " . $e->getMessage());
            }
        }
        
        Log::info("syncGrades: Synchronisation des notes terminée");
    }
}
