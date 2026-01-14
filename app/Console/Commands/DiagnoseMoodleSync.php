<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use App\Models\Course;
use App\Models\Section;
use App\Models\Assignment;

class DiagnoseMoodleSync extends Command
{
    protected $signature = 'moodle:diagnose {--course= : Moodle Course ID to test}';
    protected $description = 'Diagnostic complet de la synchronisation Moodle (sections, modules, assignments)';

    protected string $apiUrl;
    protected string $token;

    public function handle()
    {
        $this->apiUrl = config('moodle.api_url');
        $this->token = config('moodle.api_token');

        $this->info('╔══════════════════════════════════════════════════════════╗');
        $this->info('║       DIAGNOSTIC SYNCHRONISATION MOODLE                  ║');
        $this->info('╚══════════════════════════════════════════════════════════╝');
        $this->newLine();

        // Afficher config
        $this->warn("Configuration:");
        $this->line("  API URL: {$this->apiUrl}");
        $this->line("  Token: " . substr($this->token, 0, 15) . "...");
        $this->newLine();

        // Obtenir un cours à tester
        $courseId = $this->option('course');
        
        if (!$courseId) {
            // Lister les cours en DB locale
            $localCourses = Course::whereNotNull('moodle_id')->take(5)->get();
            if ($localCourses->isEmpty()) {
                $this->error("Aucun cours synchronisé en base locale !");
                $this->info("Lancez d'abord une synchronisation des cours.");
                return Command::FAILURE;
            }
            
            $this->info("Cours en base locale :");
            foreach ($localCourses as $c) {
                $this->line("  [{$c->moodle_id}] {$c->fullname}");
            }
            $courseId = $this->ask('Entrez le Moodle ID du cours à tester', $localCourses->first()->moodle_id);
        }

        $this->newLine();
        $this->info("═══ Test du cours Moodle ID: {$courseId} ═══");
        $this->newLine();

        // Test 1: Sections via API
        $this->testSectionsApi((int) $courseId);

        // Test 2: Assignments via API
        $this->testAssignmentsApi((int) $courseId);

        // Test 3: Vérifier base de données locale
        $this->checkLocalDatabase((int) $courseId);

        $this->newLine();
        $this->info('═══ FIN DU DIAGNOSTIC ═══');

        return Command::SUCCESS;
    }

    private function testSectionsApi(int $courseId): void
    {
        $this->warn("1. TEST API: core_course_get_contents (Sections & Modules)");
        
        try {
            $response = Http::timeout(15)->get($this->apiUrl, [
                'wstoken' => $this->token,
                'moodlewsrestformat' => 'json',
                'wsfunction' => 'core_course_get_contents',
                'courseid' => $courseId
            ]);

            $data = $response->json();
            
            // Vérifier erreurs API
            if (isset($data['exception'])) {
                $this->error("   ❌ ERREUR API: {$data['message']}");
                $this->error("   Code erreur: {$data['errorcode']}");
                $this->line("   → Vérifiez que le token a les permissions 'core_course_get_contents'");
                return;
            }

            if (!is_array($data)) {
                $this->error("   ❌ Réponse invalide (type: " . gettype($data) . ")");
                return;
            }

            $this->info("   ✅ Réponse reçue: " . count($data) . " section(s)");
            $this->newLine();

            $totalModules = 0;
            $assignModules = 0;

            foreach ($data as $section) {
                $sectionId = $section['id'] ?? 'N/A';
                $sectionName = $section['name'] ?: '(Section sans nom)';
                $modules = $section['modules'] ?? [];
                $moduleCount = count($modules);
                $totalModules += $moduleCount;

                $this->line("   📁 Section [{$sectionId}] \"{$sectionName}\" - {$moduleCount} module(s)");

                foreach ($modules as $mod) {
                    $modId = $mod['id'] ?? 'N/A';
                    $modName = $mod['name'] ?? 'Sans nom';
                    $modType = $mod['modname'] ?? 'unknown';
                    
                    $icon = match($modType) {
                        'assign' => '📝',
                        'quiz' => '❓',
                        'resource' => '📄',
                        'url' => '🔗',
                        'forum' => '💬',
                        'page' => '📃',
                        default => '📦'
                    };
                    
                    $this->line("      {$icon} [{$modId}] ({$modType}) {$modName}");
                    
                    if ($modType === 'assign') {
                        $assignModules++;
                    }
                }
            }

            $this->newLine();
            $this->info("   📊 Résumé: {$totalModules} modules dont {$assignModules} assignment(s)");

        } catch (\Exception $e) {
            $this->error("   ❌ Exception: " . $e->getMessage());
        }

        $this->newLine();
    }

    private function testAssignmentsApi(int $courseId): void
    {
        $this->warn("2. TEST API: mod_assign_get_assignments (Devoirs)");
        
        try {
            $response = Http::timeout(15)->get($this->apiUrl, [
                'wstoken' => $this->token,
                'moodlewsrestformat' => 'json',
                'wsfunction' => 'mod_assign_get_assignments',
                'courseids[0]' => $courseId
            ]);

            $data = $response->json();

            if (isset($data['exception'])) {
                $this->error("   ❌ ERREUR API: {$data['message']}");
                $this->error("   Code erreur: {$data['errorcode']}");
                $this->line("   → Vérifiez que le token a les permissions 'mod_assign_get_assignments'");
                return;
            }

            if (!isset($data['courses']) || !is_array($data['courses'])) {
                $this->error("   ❌ Structure de réponse inattendue");
                $this->line("   Réponse: " . substr(json_encode($data), 0, 200));
                return;
            }

            if (empty($data['courses'])) {
                $this->warn("   ⚠️ Aucun cours retourné par l'API pour ce courseId");
                return;
            }

            $course = $data['courses'][0];
            $assignments = $course['assignments'] ?? [];

            $this->info("   ✅ Cours trouvé: ID {$course['id']}");
            $this->info("   ✅ " . count($assignments) . " assignment(s) trouvé(s)");
            $this->newLine();

            foreach ($assignments as $assign) {
                $this->line("   📝 Assignment [{$assign['id']}]");
                $this->line("      Nom: {$assign['name']}");
                $this->line("      CMID: {$assign['cmid']}");
                if (!empty($assign['duedate']) && $assign['duedate'] > 0) {
                    $this->line("      Date limite: " . date('Y-m-d H:i', $assign['duedate']));
                }
                $this->line("      Intro: " . substr(strip_tags($assign['intro'] ?? ''), 0, 50) . "...");
                $this->newLine();
            }

        } catch (\Exception $e) {
            $this->error("   ❌ Exception: " . $e->getMessage());
        }

        $this->newLine();
    }

    private function checkLocalDatabase(int $moodleCourseId): void
    {
        $this->warn("3. VÉRIFICATION BASE DE DONNÉES LOCALE");

        // Cours local
        $course = Course::where('moodle_id', $moodleCourseId)->first();
        if (!$course) {
            $this->error("   ❌ Cours non trouvé en base locale (moodle_id: {$moodleCourseId})");
            return;
        }

        $this->info("   ✅ Cours local trouvé: ID {$course->id} - {$course->fullname}");

        // Sections
        $sections = Section::where('course_id', $course->id)->get();
        $this->info("   📁 Sections en base: " . $sections->count());
        foreach ($sections as $s) {
            $this->line("      [{$s->moodle_id}] {$s->name}");
        }

        // Assignments
        $assignments = Assignment::where('course_id', $course->id)->whereNotNull('moodle_id')->get();
        $this->info("   📝 Assignments Moodle en base: " . $assignments->count());
        foreach ($assignments as $a) {
            $this->line("      [{$a->moodle_id}] {$a->name}");
        }

        if ($sections->isEmpty()) {
            $this->newLine();
            $this->error("   ⚠️ PROBLÈME DÉTECTÉ: Aucune section en base !");
            $this->line("   Causes possibles:");
            $this->line("   1. La synchronisation n'a pas encore été lancée");
            $this->line("   2. L'API core_course_get_contents ne retourne pas de sections");
            $this->line("   3. Erreur dans le traitement des sections (voir logs)");
        }

        if ($assignments->isEmpty()) {
            $this->newLine();
            $this->warn("   ⚠️ Aucun assignment Moodle en base pour ce cours");
        }
    }
}
