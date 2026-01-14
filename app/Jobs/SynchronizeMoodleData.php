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
use App\Services\MoodleAssignmentService;
use App\Models\Category;
use App\Models\Course;
use App\Models\Section;
use App\Models\Module;
use App\Models\User;
use Carbon\Carbon;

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
        MoodleAssignmentService $moodleAssignmentService
    ): void
    {
        $this->updateProgress(0, 'Démarrage de la synchronisation...');

        try {
            // 1. Vérifications
            if (!$moodleCourseService->isServerAvailable()) {
                throw new \Exception('Le serveur Moodle n\'est pas disponible.');
            }

            // 2. Catégories
            $this->updateProgress(10, 'Synchronisation des catégories...');
            $this->syncCategories($moodleCategoryService);

            // 3. Cours
            $this->updateProgress(30, 'Synchronisation des cours...');
            $this->syncCourses($moodleCourseService);

            // 4. Utilisateurs
            $this->updateProgress(50, 'Synchronisation des utilisateurs...');
            $this->syncUsers($moodleUserService);

            // 5. Sections, Modules et Assignments (Nouveau !)
            $this->updateProgress(70, 'Synchronisation du contenu des cours...');
            $this->syncContent($moodleSectionService, $moodleAssignmentService);

            $this->updateProgress(100, 'Synchronisation terminée avec succès !');

        } catch (\Exception $e) {
            Log::error("Erreur Sync (Job {$this->jobId}): " . $e->getMessage());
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
        ], 600);
    }

    protected function syncCategories($service)
    {
        $categories = $service->getToutesCategories();
        if (!is_array($categories) || (isset($categories[0]['errorcode']))) return;

        $ids = array_column($categories, 'id');
        foreach ($categories as $cat) {
            Category::updateOrCreate(
                ['moodle_id' => $cat['id']],
                ['name' => $cat['name']]
            );
        }
        Category::whereNotNull('moodle_id')->whereNotIn('moodle_id', $ids)->delete();
    }

    protected function syncCourses($service)
    {
        $courses = $service->getAllCourses();
        if (!is_array($courses)) return;

        // On ignore le premier élément souvent vide ou générique dans Moodle (site home)
        $coursesToSync = array_slice($courses, 1); 
        $ids = array_column($coursesToSync, 'id');

        foreach ($coursesToSync as $data) {
            $catId = null;
            if (isset($data['categoryid'])) {
                $catId = Category::where('moodle_id', $data['categoryid'])->value('id');
            }

            Course::updateOrCreate(
                ['moodle_id' => $data['id']],
                [
                    'fullname' => $data['fullname'] ?? 'Inconnu',
                    'shortname' => $data['shortname'] ?? 'Inc',
                    'summary' => $data['summary'] ?? '',
                    'numsections' => $data['numsections'] ?? 0,
                    'startdate' => (!empty($data['startdate']) && $data['startdate'] > 0) ? Carbon::createFromTimestamp($data['startdate']) : null,
                    'enddate' => (!empty($data['enddate']) && $data['enddate'] > 0) ? Carbon::createFromTimestamp($data['enddate']) : null,
                    'category_id' => $catId,
                    'image' => $data['courseimage'] ?? null // Correction: champ souvent nommé 'courseimage'
                ]
            );
        }
        Course::whereNotNull('moodle_id')->whereNotIn('moodle_id', $ids)->delete();
    }

    protected function syncUsers($service)
    {
        $usersData = $service->getUsers();
        if (!isset($usersData['users'])) return;
        
        $users = $usersData['users'];
        
        foreach ($users as $data) {
            // Logique simplifiée pour éviter les doublons email
            $user = User::where('moodle_id', $data['id'])->first();
            if (!$user) {
                $user = User::where('email', $data['email'])->first();
            }

            if ($user) {
                $user->update([
                    'moodle_id' => $data['id'],
                    'name' => $data['fullname'],
                    'profile_picture' => $data['profileimageurl'] ?? null,
                ]);
            } else {
                User::create([
                    'moodle_id' => $data['id'],
                    'name' => $data['fullname'],
                    'email' => $data['email'],
                    'password' => bcrypt('password_par_defaut'), // A changer en prod
                    'profile_picture' => $data['profileimageurl'] ?? null,
                ]);
            }
        }
        // On ne supprime pas les users locaux pour éviter de casser l'historique
    }

    protected function syncContent($sectionService, $assignmentService)
    {
        // Augmenter le temps d'exécution pour éviter les timeouts sur les gros volumes
        set_time_limit(300); // 5 minutes

        $localCourses = Course::whereNotNull('moodle_id')->get();
        $totalCourses = $localCourses->count();
        $currentCourseIndex = 0;

        foreach ($localCourses as $course) {
            $currentCourseIndex++;
            // Calcul de progression entre 70% et 95%
            $progress = 70 + (int)(($currentCourseIndex / $totalCourses) * 25);
            $this->updateProgress($progress, "Analyse cours {$currentCourseIndex}/{$totalCourses} : " . substr($course->fullname, 0, 20) . "...");
            Log::info("Début sync contenu cours: {$course->fullname} (ID: {$course->moodle_id})");

            try {
                // 1. Récupérer Sections & Modules via core_course_get_contents
                Log::info("Appel listerSectionsCours pour cours {$course->moodle_id}");
                $sectionsData = $sectionService->listerSectionsCours($course->moodle_id);
                
                // Correction : Vérification stricte du type de retour
                if (!is_array($sectionsData)) {
                    Log::warning("Données sections invalides (non-tableau) pour cours {$course->moodle_id}. Type reçu : " . gettype($sectionsData));
                    $sectionsData = []; // On force un tableau vide pour éviter le crash
                } else {
                    Log::info("Réponse listerSectionsCours reçue. Nb sections: " . count($sectionsData));
                }

                // Collecter les modules de type 'assign' pour synchronisation
                $assignModulesData = [];

                if (empty($sectionsData)) {
                    Log::info("Aucune section trouvée pour le cours {$course->moodle_id}, passage au cours suivant.");
                } else {
                    foreach ($sectionsData as $sectionData) {
                        // Double check si sectionData est bien un tableau
                        if (!is_array($sectionData) || !isset($sectionData['id'])) {
                            continue;
                        }

                        // Sync Section
                        $section = Section::updateOrCreate(
                            ['moodle_id' => $sectionData['id']],
                            [
                                'name' => $sectionData['name'] ?: 'Section sans nom',
                                'course_id' => $course->id
                            ]
                        );
                        Log::info("Section créée/mise à jour: {$section->name} (Moodle ID: {$sectionData['id']})");

                        // Sync Modules dans la section
                        if (isset($sectionData['modules']) && is_array($sectionData['modules'])) {
                            foreach ($sectionData['modules'] as $modData) {
                                if (!is_array($modData) || !isset($modData['id'])) continue;

                                $createdModule = Module::updateOrCreate(
                                    ['moodle_id' => $modData['id']],
                                    [
                                        'name' => $modData['name'] ?? 'Module sans nom',
                                        'modname' => $modData['modname'] ?? 'unknown',
                                        'modplural' => $modData['modplural'] ?? null,
                                        'downloadcontent' => $modData['downloadcontent'] ?? true,
                                        'section_id' => $section->id,
                                        'file_path' => isset($modData['contents'][0]['fileurl']) 
                                            ? $modData['contents'][0]['fileurl'] . '&token=' . config('moodle.api_token')
                                            : null
                                    ]
                                );
                                Log::info("Module créé/mis à jour: {$createdModule->name} (Moodle ID: {$modData['id']}, Local ID: {$createdModule->id}, Type: {$createdModule->modname})");

                                // Collecter les modules de type 'assign' pour synchronisation ultérieure
                                if (($modData['modname'] ?? '') === 'assign') {
                                    $assignModulesData[] = [
                                        'module' => $createdModule,
                                        'modData' => $modData,
                                        'course' => $course
                                    ];
                                }
                            }
                        }
                    }
                }
                Log::info("Fin traitement sections/modules pour cours {$course->moodle_id}");

                // 2. Synchroniser les Assignments
                // D'abord essayer via l'API mod_assign_get_assignments
                Log::info("Début syncAssignmentsWithModules pour cours {$course->moodle_id}");
                $assignmentService->syncAssignmentsWithModules($course->moodle_id);
                
                // Puis utiliser les données des modules 'assign' comme fallback
                if (!empty($assignModulesData)) {
                    Log::info("Sync fallback: " . count($assignModulesData) . " modules assign trouvés via core_course_get_contents");
                    $assignmentService->syncAssignmentsFromModuleData($assignModulesData);
                }
                
                Log::info("Fin syncAssignmentsWithModules pour cours {$course->moodle_id}");

            } catch (\Exception $e) {
                Log::error("Erreur lors de la sync du contenu pour le cours {$course->id}: " . $e->getMessage());
                // On continue avec le cours suivant même si celui-ci plante
            }
        }
    }
}
