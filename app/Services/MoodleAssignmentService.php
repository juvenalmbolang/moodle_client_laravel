<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Module;
use App\Models\Assignment;
use App\Models\Course;
use Carbon\Carbon;

class MoodleAssignmentService
{
    protected string $apiUrl;
    protected string $token;
    protected array $defaultParams;
    protected string $logFilePath;

    public function __construct()
    {
        $this->apiUrl = config('moodle.api_url');
        $this->token = config('moodle.api_token');
        $this->defaultParams = [
            'wstoken' => $this->token,
            'moodlewsrestformat' => 'json'
        ];

        $this->logFilePath = storage_path('logs/moodle_actions.txt');
    }

    /**
     * Log an action to the sync file
     */
    public function logAction(string $action, array $data): void
    {
        $logEntry = [
            'timestamp' => now()->toIso8601String(),
            'action' => $action,
            'data' => $data
        ];

        $logLine = json_encode($logEntry) . PHP_EOL;
        file_put_contents($this->logFilePath, $logLine, FILE_APPEND);

        Log::info("Moodle assignment action logged: {$action}");
    }

    /**
     * Récupérer tous les assignments d'un cours
     */

public function getAssignmentsByCourseId(int $courseId): array
{
    try {
        $params = array_merge($this->defaultParams, [
            'wsfunction' => 'mod_assign_get_assignments',
            'courseids[0]' => $courseId
        ]);

        $response = Http::get($this->apiUrl, $params);
        $data = $response->json();
        // Vérification approfondie pour récupérer les assignments
        if (isset($data['courses']) && is_array($data['courses']) && !empty($data['courses'])) {
            $assignments = $data['courses'][0]['assignments'] ?? [];

            // Vérification supplémentaire pour s'assurer que les assignments sont bien un tableau
            if (is_array($assignments)) {
                return $assignments;
            }

            Log::warning('Les assignments ne sont pas un tableau valide.', ['course_id' => $courseId]);
            return [];
        }

        Log::warning('Aucun cours trouvé ou réponse API invalide.', ['course_id' => $courseId]);
        return [];
    } catch (\Exception $e) {
        Log::error('Erreur API Moodle (getAssignmentsByCourseId): ' . $e->getMessage(), ['course_id' => $courseId]);
        return [];
    }
}

    /**
     * Récupérer les détails d'un assignment spécifique
     */
    public function getAssignmentById(int $assignmentId): array
    {
        try {
            $params = array_merge($this->defaultParams, [
                'wsfunction' => 'mod_assign_get_assignments',
                'assignmentids[0]' => $assignmentId
            ]);

            $response = Http::get($this->apiUrl, $params);
            $data = $response->json();

            if (isset($data['courses']) && !empty($data['courses']) && 
                isset($data['courses'][0]['assignments']) && !empty($data['courses'][0]['assignments'])) {
                return $data['courses'][0]['assignments'][0];
            }

            return [];
        } catch (\Exception $e) {
            Log::error('Erreur API Moodle (getAssignmentById): ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Synchroniser les assignments avec les modules existants et créer les entrées Assignment
     */
    public function syncAssignmentsWithModules(int $moodleCourseId): void
    {
        try {
            Log::info("Début syncAssignmentsWithModules pour cours Moodle ID: $moodleCourseId");
            
            // 1. Récupérer le cours local correspondant
            $course = Course::where('moodle_id', $moodleCourseId)->first();
            if (!$course) {
                Log::warning("Cours local non trouvé pour Moodle ID: $moodleCourseId");
                return;
            }
            
            // 2. Récupérer les assignments depuis l'API Moodle
            $assignments = $this->getAssignmentsByCourseId($moodleCourseId);
            Log::info("Nb assignments trouvés pour cours $moodleCourseId: " . count($assignments));

            if (empty($assignments)) {
                Log::info("Aucun assignment à synchroniser pour le cours $moodleCourseId");
                return;
            }

            // Collecter les IDs Moodle pour suppression des orphelins
            $syncedMoodleIds = [];

            foreach ($assignments as $assignmentData) {
                $assignmentId = $assignmentData['id'] ?? null;
                $cmid = $assignmentData['cmid'] ?? null;
                $name = $assignmentData['name'] ?? 'Nom inconnu';
                
                Log::info("Traitement assignment: $name (ID Moodle: $assignmentId, CMID: $cmid)");

                if (!$assignmentId) {
                    Log::warning("Assignment sans ID Moodle ignoré: $name");
                    continue;
                }

                $syncedMoodleIds[] = $assignmentId;

                // 3. Rechercher le module correspondant
                $module = $this->findCorrespondingModule($cmid, $name, $moodleCourseId);

                // 4. Préparer les dates
                $duedate = $this->parseTimestamp($assignmentData['duedate'] ?? null);
                $allowsubmissionsfromdate = $this->parseTimestamp($assignmentData['allowsubmissionsfromdate'] ?? null);
                $cutoffdate = $this->parseTimestamp($assignmentData['cutoffdate'] ?? null);
                $gradingduedate = $this->parseTimestamp($assignmentData['gradingduedate'] ?? null);

                // 5. Nettoyer les contenus
                $intro = $this->cleanHtmlContent($assignmentData['intro'] ?? '');
                $activity = $this->cleanHtmlContent($assignmentData['activity'] ?? '');

                // 6. Créer ou mettre à jour l'Assignment dans la base de données locale
                $assignment = Assignment::updateOrCreate(
                    ['moodle_id' => $assignmentId],
                    [
                        'cmid' => $cmid,
                        'name' => $name,
                        'intro' => $intro,
                        'activity' => $activity,
                        'duedate' => $duedate,
                        'allowsubmissionsfromdate' => $allowsubmissionsfromdate,
                        'cutoffdate' => $cutoffdate,
                        'gradingduedate' => $gradingduedate,
                        'maxattempts' => $assignmentData['maxattempts'] ?? 1,
                        'grade' => $assignmentData['grade'] ?? 100,
                        'attemptnumber' => 0,
                        'course_id' => $course->id,
                        'module_id' => $module?->id,
                        'published' => true, // Les devoirs Moodle sont considérés comme publiés
                    ]
                );

                Log::info("Assignment créé/mis à jour en DB locale", [
                    'local_id' => $assignment->id,
                    'moodle_id' => $assignmentId,
                    'cmid' => $cmid,
                    'name' => $name,
                    'course_local_id' => $course->id,
                    'module_local_id' => $module?->id,
                ]);

                // 7. Si un module existe, enrichir ses données également
                if ($module) {
                    $module->update([
                        'assignment_id' => $assignmentId,
                        'intro' => $intro,
                        'activity' => $activity,
                        'duedate' => $duedate,
                        'allowsubmissionsfromdate' => $allowsubmissionsfromdate,
                        'gradingduedate' => $gradingduedate,
                        'maxattempts' => $assignmentData['maxattempts'] ?? 1,
                        'grade' => $assignmentData['grade'] ?? 100,
                    ]);
                    
                    // Mettre à jour moodle_id du module si nécessaire
                    if ($cmid && $module->moodle_id !== $cmid) {
                        $module->update(['moodle_id' => $cmid]);
                    }

                    Log::info("Module enrichi avec données assignment", [
                        'module_id' => $module->id,
                        'assignment_moodle_id' => $assignmentId,
                    ]);
                }

                $this->logAction('assignment_sync', [
                    'assignment_local_id' => $assignment->id,
                    'assignment_moodle_id' => $assignmentId,
                    'cmid' => $cmid,
                    'name' => $name,
                    'course_id' => $course->id,
                ]);
            }

            // 8. Supprimer les assignments locaux qui n'existent plus sur Moodle
            $deletedCount = Assignment::where('course_id', $course->id)
                ->whereNotNull('moodle_id')
                ->whereNotIn('moodle_id', $syncedMoodleIds)
                ->delete();
            
            if ($deletedCount > 0) {
                Log::info("Assignments orphelins supprimés: $deletedCount pour cours {$course->id}");
            }

            Log::info("Fin syncAssignmentsWithModules pour cours $moodleCourseId - Total synchronisés: " . count($syncedMoodleIds));

        } catch (\Exception $e) {
            Log::error("Erreur lors de la synchronisation des assignments pour cours $moodleCourseId: " . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    /**
     * Rechercher le module correspondant à un assignment
     */
    private function findCorrespondingModule(?int $cmid, string $name, int $moodleCourseId): ?Module
    {
        if (!$cmid) {
            return null;
        }

        // Stratégie 1 : Par CMID (Course Module ID)
        $module = Module::where('moodle_id', $cmid)->first();
        
        if ($module) {
            Log::info("Module trouvé par CMID: $cmid (ID local: {$module->id})");
            return $module;
        }

        // Stratégie 2 : Par nom et appartenance au cours
        $module = Module::where('name', $name)
            ->whereHas('section', function ($q) use ($moodleCourseId) {
                $q->whereHas('course', function ($q2) use ($moodleCourseId) {
                    $q2->where('moodle_id', $moodleCourseId);
                });
            })
            ->first();
        
        if ($module) {
            Log::info("Module trouvé par NOM '$name' pour cours $moodleCourseId (ID local: {$module->id}). Mise à jour du moodle_id.");
            $module->update(['moodle_id' => $cmid]);
            return $module;
        }

        Log::warning("Aucun module trouvé pour CMID: $cmid, Nom: $name, Cours: $moodleCourseId");
        return null;
    }

    /**
     * Parser un timestamp Moodle en objet Carbon
     */
    private function parseTimestamp($timestamp): ?Carbon
    {
        if (empty($timestamp) || $timestamp <= 0) {
            return null;
        }
        return Carbon::createFromTimestamp($timestamp);
    }

    /**
     * Synchroniser les assignments à partir des données de modules (fallback)
     * Utilisé quand mod_assign_get_assignments échoue (utilisateur non inscrit)
     * Les données viennent de core_course_get_contents
     * 
     * @param array $assignModulesData Tableau de ['module' => Module, 'modData' => array, 'course' => Course]
     */
    public function syncAssignmentsFromModuleData(array $assignModulesData): void
    {
        Log::info("syncAssignmentsFromModuleData: Traitement de " . count($assignModulesData) . " modules assign");

        foreach ($assignModulesData as $data) {
            try {
                $module = $data['module'];
                $modData = $data['modData'];
                $course = $data['course'];

                $cmid = $modData['id'] ?? null; // Course Module ID (CMID)
                $instanceId = $modData['instance'] ?? null; // Assignment ID dans Moodle
                $name = $modData['name'] ?? 'Devoir sans nom';

                if (!$cmid || !$instanceId) {
                    Log::warning("Module assign incomplet, ignoré: " . json_encode($modData));
                    continue;
                }

                // Extraire les dates depuis customdata si disponible
                $customData = [];
                if (!empty($modData['customdata'])) {
                    $customData = json_decode($modData['customdata'], true) ?? [];
                }

                $duedate = $this->parseTimestamp($customData['duedate'] ?? null);
                $allowsubmissionsfromdate = $this->parseTimestamp($customData['allowsubmissionsfromdate'] ?? null);

                // Vérifier si l'assignment existe déjà (créé par syncAssignmentsWithModules)
                $existingAssignment = Assignment::where('moodle_id', $instanceId)->first();
                
                if ($existingAssignment) {
                    Log::info("Assignment déjà existant (via API): {$name} (Moodle ID: {$instanceId})");
                    // S'assurer que le module_id est bien lié
                    if (!$existingAssignment->module_id && $module) {
                        $existingAssignment->update(['module_id' => $module->id]);
                    }
                    continue;
                }

                // Créer l'assignment avec les données disponibles (limitées mais suffisantes)
                $assignment = Assignment::updateOrCreate(
                    ['moodle_id' => $instanceId],
                    [
                        'cmid' => $cmid,
                        'name' => $name,
                        'intro' => '', // Non disponible via core_course_get_contents
                        'activity' => '',
                        'duedate' => $duedate,
                        'allowsubmissionsfromdate' => $allowsubmissionsfromdate,
                        'cutoffdate' => null,
                        'gradingduedate' => null,
                        'maxattempts' => 1,
                        'grade' => 100,
                        'attemptnumber' => 0,
                        'course_id' => $course->id,
                        'module_id' => $module->id,
                        'published' => true,
                    ]
                );

                Log::info("Assignment créé via fallback (core_course_get_contents)", [
                    'local_id' => $assignment->id,
                    'moodle_id' => $instanceId,
                    'cmid' => $cmid,
                    'name' => $name,
                    'course_id' => $course->id,
                ]);

                // Mettre à jour le module avec l'assignment_id
                $module->update([
                    'assignment_id' => $instanceId,
                    'duedate' => $duedate,
                    'allowsubmissionsfromdate' => $allowsubmissionsfromdate,
                ]);

                $this->logAction('assignment_sync_fallback', [
                    'assignment_local_id' => $assignment->id,
                    'assignment_moodle_id' => $instanceId,
                    'cmid' => $cmid,
                    'name' => $name,
                    'source' => 'core_course_get_contents',
                ]);

            } catch (\Exception $e) {
                Log::error("Erreur syncAssignmentsFromModuleData pour module: " . ($modData['name'] ?? 'unknown'), [
                    'error' => $e->getMessage()
                ]);
            }
        }
    }

    /**
     * Nettoyer le contenu HTML pour le stockage
     */
    private function cleanHtmlContent(string $content): string
    {
        // Supprimer les balises HTML mais garder le contenu textuel
        $cleanContent = strip_tags($content);
        
        // Remplacer les entités HTML
        $cleanContent = html_entity_decode($cleanContent, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        // Nettoyer les espaces en trop
        $cleanContent = trim(preg_replace('/\s+/', ' ', $cleanContent));
        
        return $cleanContent;
    }

    /**
     * Créer un nouvel assignment
     */
    public function createAssignment(int $courseId, array $assignmentData): array
    {
        try {
            $params = array_merge($this->defaultParams, [
                'wsfunction' => 'mod_assign_save_assignment',
                'assignmentdata' => $assignmentData
            ]);

            $response = Http::post($this->apiUrl, $params);
            return $response->json();
        } catch (\Exception $e) {
            Log::error('Erreur API Moodle (createAssignment): ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Récupérer les soumissions d'un assignment
     */
    public function getAssignmentSubmissions(int $assignmentId): array
    {
        try {
            $params = array_merge($this->defaultParams, [
                'wsfunction' => 'mod_assign_get_submissions',
                'assignmentids[0]' => $assignmentId
            ]);

            $response = Http::get($this->apiUrl, $params);
            return $response->json();
        } catch (\Exception $e) {
            Log::error('Erreur API Moodle (getAssignmentSubmissions): ' . $e->getMessage());
            return [];
        }
    }



public function getAssignmentDetails(int $moduleId, int $courseId): ?array
{
    try {
        // 1. Récupérer tous les assignments du cours
        $assignments = $this->getAssignmentsByCourseId($courseId);
        Log::info("Assignments trouvés pour le cours ", $assignments);

        // 2. Trouver l'assignment correspondant au module_id (cmid)
        foreach ($assignments as $assignment) {
            if (isset($assignment['cmid']) && $assignment['cmid'] == $moduleId) {
                Log::info("Assignment trouvé:", $assignment);
                
                // 3. Récupérer le fichier PDF (premier fichier d'intro si existe)
                $pdfData = null;
                if (!empty($assignment['introattachments'])) {
                    $firstFile = $assignment['introattachments'][0];
                    if ($firstFile['mimetype'] === 'application/pdf') {
                        $pdfData = [
                            'filename' => $firstFile['filename'],
                            'fileurl' => str_replace(
                                '?forcedownload=1', 
                                '?token='.$this->token, 
                                $firstFile['fileurl']
                            ),
                            'filesize' => $this->formatFileSize($firstFile['filesize'])
                        ];
                    }
                }

                // 4. Formater les données à retourner
                $result = [
                    'id' => $assignment['id'] ?? null,
                    'name' => $assignment['name'] ?? '',
                    'intro' => $this->cleanHtmlContent($assignment['intro'] ?? ''),
                    'activity' => $this->cleanHtmlContent($assignment['activity'] ?? ''),
                    'duedate' => $assignment['duedate'] ?? null,
                    'allowsubmissionsfromdate' => $assignment['allowsubmissionsfromdate'] ?? null,
                    'gradingduedate' => $assignment['gradingduedate'] ?? null,
                    'maxattempts' => $assignment['maxattempts'] ?? 1,
                    'grade' => $assignment['grade'] ?? 100,
                    'pdf_file' => $pdfData
                ];

                //Log::info('Données de l\'assignment à retourner:', $result);
                return $result;
            }
        }

        return null;
    } catch (\Exception $e) {
        Log::error('Erreur dans getAssignmentDetails: '.$e->getMessage(), [
            'module_id' => $moduleId,
            'course_id' => $courseId
        ]);
        return null;
    }
}

    // Fonctions utilitaires ajoutées
    private function formatFileSize(int $bytes): string 
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2).' MB';
        }
        return round($bytes / 1024, 2).' KB';
    }

    private function extractImportantConfigs(array $configs): array
    {
        $important = [
            'maxattempts' => 1,
            'teamsubmission' => 0,
            'requireallteammemberssubmit' => 0
        ];

        foreach ($configs as $config) {
            if (array_key_exists($config['name'], $important)) {
                $important[$config['name']] = $config['value'];
            }
        }

        return $important;
    }
}