<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\MoodleSectionService;
use App\Services\MoodleAssignmentService;
use App\Models\Course;
use App\Models\Section;
use App\Models\Module;
use App\Models\Assignment;
use Illuminate\Support\Facades\Log;

class SyncMoodleNow extends Command
{
    protected $signature = 'moodle:sync-now {--course= : Moodle Course ID spécifique à synchroniser}';
    protected $description = 'Synchronise immédiatement les sections, modules et assignments depuis Moodle';

    public function handle(MoodleSectionService $sectionService, MoodleAssignmentService $assignmentService)
    {
        $this->info('=== Synchronisation Moodle en cours ===');
        $this->newLine();

        $courseId = $this->option('course');

        if ($courseId) {
            $courses = Course::where('moodle_id', $courseId)->get();
            if ($courses->isEmpty()) {
                $this->error("Cours Moodle ID {$courseId} non trouvé en base locale");
                return Command::FAILURE;
            }
        } else {
            $courses = Course::whereNotNull('moodle_id')->get();
        }

        $this->info("Traitement de " . $courses->count() . " cours...");
        $this->newLine();

        foreach ($courses as $course) {
            $this->syncCourse($course, $sectionService, $assignmentService);
        }

        $this->newLine();
        $this->info('=== Synchronisation terminée ===');
        return Command::SUCCESS;
    }

    private function syncCourse(Course $course, MoodleSectionService $sectionService, MoodleAssignmentService $assignmentService)
    {
        $this->warn("📚 Cours: {$course->fullname} (Moodle ID: {$course->moodle_id})");

        try {
            // 1. Récupérer les sections via API
            $sectionsData = $sectionService->listerSectionsCours($course->moodle_id);

            if (!is_array($sectionsData) || isset($sectionsData['exception'])) {
                $this->error("   ❌ Erreur API sections: " . ($sectionsData['message'] ?? 'Réponse invalide'));
                return;
            }

            $this->info("   📁 Sections reçues: " . count($sectionsData));

            $assignModulesData = [];
            $sectionCount = 0;
            $moduleCount = 0;

            foreach ($sectionsData as $sectionData) {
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
                $sectionCount++;

                // Sync Modules
                if (isset($sectionData['modules']) && is_array($sectionData['modules'])) {
                    foreach ($sectionData['modules'] as $modData) {
                        if (!is_array($modData) || !isset($modData['id'])) continue;

                        $module = Module::updateOrCreate(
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
                        $moduleCount++;

                        // Collecter les modules assign
                        if (($modData['modname'] ?? '') === 'assign') {
                            $assignModulesData[] = [
                                'module' => $module,
                                'modData' => $modData,
                                'course' => $course
                            ];
                            $this->line("      📝 Assignment trouvé: {$module->name} (CMID: {$modData['id']}, Instance: {$modData['instance']})");
                        }
                    }
                }
            }

            $this->info("   ✅ Sections sync: {$sectionCount}, Modules sync: {$moduleCount}");

            // 2. Sync Assignments via API (peut échouer si pas inscrit)
            $this->line("   🔄 Tentative sync assignments via API...");
            $assignmentService->syncAssignmentsWithModules($course->moodle_id);

            // 3. Fallback: utiliser les données des modules
            if (!empty($assignModulesData)) {
                $this->line("   🔄 Sync fallback pour " . count($assignModulesData) . " assignment(s)...");
                $assignmentService->syncAssignmentsFromModuleData($assignModulesData);
            }

            // Vérifier le résultat
            $assignmentsInDb = Assignment::where('course_id', $course->id)->whereNotNull('moodle_id')->count();
            $this->info("   ✅ Assignments en base: {$assignmentsInDb}");

        } catch (\Exception $e) {
            $this->error("   ❌ Erreur: " . $e->getMessage());
            Log::error("SyncMoodleNow erreur", ['course_id' => $course->id, 'error' => $e->getMessage()]);
        }

        $this->newLine();
    }
}
