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
use App\Models\Category;
use App\Models\Course;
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
        MoodleUserService $moodleUserService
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
            $this->updateProgress(40, 'Synchronisation des cours...');
            $this->syncCourses($moodleCourseService);

            // 4. Utilisateurs
            $this->updateProgress(70, 'Synchronisation des utilisateurs...');
            $this->syncUsers($moodleUserService);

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

    protected function syncCourses($service)
    {
        $moodleCourses = $service->getAllCourses();
        if (empty($moodleCourses)) return;

        $moodleCourseIds = array_column($moodleCourses, 'id');
        
        // Skip first element if it is site root (usually id 1)
        foreach (array_slice($moodleCourses, 1) as $moodleCourse) {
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
                } else {
                    Course::create(array_merge($courseData, ['moodle_id' => $moodleCourse['id']]));
                }
            }
        }
        
        Course::whereNotNull('moodle_id')->whereNotIn('moodle_id', $moodleCourseIds)->delete();
    }

    protected function syncUsers($service)
    {
        $data = $service->getUsers();
        if (!isset($data['users']) || !is_array($data['users'])) return;
        
        $moodleUsers = $data['users'];

        foreach ($moodleUsers as $moodleUser) {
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
            } else {
                $existingUserByEmail = User::where('moodle_id', null)
                    ->where('email', $moodleUser['email'])
                    ->first();

                if ($existingUserByEmail) {
                    $existingUserByEmail->update(array_merge($userData, [
                        'moodle_id' => $moodleUser['id'],
                        'password' => bcrypt('defaultpassword'),
                    ]));
                } else {
                    User::create(array_merge($userData, [
                        'moodle_id' => $moodleUser['id'],
                        'password' => bcrypt('defaultpassword'),
                    ]));
                }
            }
        }
    }
}
