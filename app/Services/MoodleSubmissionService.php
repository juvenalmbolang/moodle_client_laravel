<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\User;
use App\Models\Submission;

class MoodleSubmissionService
{
    protected $apiUrl;
    protected $token;

    public function __construct()
    {
        $this->apiUrl = config('moodle.api_url');
        $this->token = config('moodle.api_token');
    }

    public function getSubmissions($assignmentId)
    {
        try {
            $response = Http::get($this->apiUrl, [
                'wstoken' => $this->token,
                'wsfunction' => 'mod_assign_get_submissions',
                'assignmentids[0]' => $assignmentId,
                'moodlewsrestformat' => 'json'
            ]);

            $data = $response->json();
            
            // Logique pour traiter la réponse et synchroniser avec la base locale
            if (isset($data['assignments'][0]['submissions'])) {
                return $this->syncLocalSubmissions($data['assignments'][0]['submissions'], $assignmentId);
            }

            return [];
        } catch (\Exception $e) {
            Log::error("Error fetching submissions: " . $e->getMessage());
            return [];
        }
    }

    protected function syncLocalSubmissions(array $moodleSubmissions, $assignmentId)
    {
        $syncedSubmissions = [];
        
        foreach ($moodleSubmissions as $submission) {
            $user = User::where('moodle_id', $submission['userid'])->first();
            
            if (!$user) continue;
            
            $localSubmission = Submission::updateOrCreate(
                [
                    'assignment_id' => $assignmentId,
                    'user_id' => $user->id,
                    'attempt_number' => $submission['attemptnumber']
                ],
                [
                    'status' => $submission['status'],
                    'submitted_at' => $submission['timemodified'] ? now()->setTimestamp($submission['timemodified']) : null,
                ]
            );

            // Traitement du contenu texte
            foreach ($submission['plugins'] as $plugin) {
                if ($plugin['type'] === 'onlinetext' && isset($plugin['editorfields'][0]['text'])) {
                    $localSubmission->content = $plugin['editorfields'][0]['text'];
                    $localSubmission->save();
                }
            }

            $syncedSubmissions[] = $localSubmission;
        }

        return $syncedSubmissions;
    }

    public function saveGrade($assignmentId, $userId, $grade, $feedback)
    {
        try {
            $response = Http::post($this->apiUrl, [
                'wstoken' => $this->token,
                'wsfunction' => 'mod_assign_save_grade',
                'assignmentid' => $assignmentId,
                'userid' => $userId,
                'grade' => $grade,
                'plugindata[assignfeedback_comments][text]' => $feedback,
                'moodlewsrestformat' => 'json'
            ]);

            return $response->successful();
        } catch (\Exception $e) {
            Log::error("Error saving grade: " . $e->getMessage());
            return false;
        }
    }

    public function submitAssignment($assignmentId, $userId, $textContent = null, $filePath = null)
    {
        try {
            Log::info("submitAssignment called: assignmentId={$assignmentId}, userId={$userId}, hasText=" . (!empty($textContent)) . ", hasFile=" . ($filePath ? 'yes' : 'no'));

            // Build params with flat array format for Moodle API compatibility
            $params = [
                'wstoken' => $this->token,
                'wsfunction' => 'mod_assign_save_submission',
                'moodlewsrestformat' => 'json',
                'assignmentid' => $assignmentId,
            ];

            // 1. Gestion du texte en ligne
            if (!empty($textContent)) {
                $params['plugindata[onlinetext_editor][text]'] = $textContent;
                $params['plugindata[onlinetext_editor][format]'] = 1; // HTML
                $params['plugindata[onlinetext_editor][itemid]'] = 0;
            }

            // 2. Gestion du fichier (File Submission)
            if ($filePath && file_exists($filePath)) {
                $draftItemId = $this->uploadFileToDraft($filePath);
                if ($draftItemId) {
                    $params['plugindata[files_filemanager]'] = $draftItemId;
                    Log::info("Fichier uploadé, draftItemId: {$draftItemId}");
                } else {
                    Log::error("Échec de l'upload du fichier vers le brouillon Moodle.");
                    // Continue without file if text exists
                    if (empty($textContent)) {
                        return false;
                    }
                }
            }

            // Vérifier qu'on a quelque chose à soumettre
            if (!isset($params['plugindata[onlinetext_editor][text]']) && !isset($params['plugindata[files_filemanager]'])) {
                Log::warning("Rien à soumettre pour l'assignment {$assignmentId}");
                return false;
            }

            Log::info("mod_assign_save_submission params: " . json_encode($params));
            
            $response = Http::asForm()->post($this->apiUrl, $params);
            $data = $response->json();
            
            Log::info("mod_assign_save_submission response: " . json_encode($data));
            
            if (isset($data['errorcode']) || isset($data['exception'])) {
                Log::error("Erreur mod_assign_save_submission: " . json_encode($data));
                return false;
            }
            
            // Vérifier les warnings retournés par Moodle (format tableau avec warningcode)
            if (is_array($data) && isset($data[0]['warningcode'])) {
                Log::error("Warning mod_assign_save_submission: " . json_encode($data));
                return false;
            }

            // 3. Submit for grading (Optionnel, selon config du devoir)
            // Si le devoir requiert un bouton "Envoyer", il faut appeler ceci.
            
            $submitParams = [
                'wstoken' => $this->token,
                'wsfunction' => 'mod_assign_submit_for_grading',
                'moodlewsrestformat' => 'json',
                'assignmentid' => $assignmentId,
                'acceptsubmissionstatement' => 1,
            ];
            
            $submitResponse = Http::asForm()->post($this->apiUrl, $submitParams);
            $submitData = $submitResponse->json();
            
            // Log but don't fail if submit_for_grading fails (some assignments don't require it)
            if (isset($submitData['errorcode'])) {
                Log::warning("mod_assign_submit_for_grading warning: " . json_encode($submitData));
            } else {
                Log::info("Soumission confirmée pour notation.");
            }

            return true;

        } catch (\Exception $e) {
            Log::error("Exception in submitAssignment: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Upload a file to Moodle Draft Area using webservice/upload.php
     * Returns the itemid (draft ID) or null
     */
    protected function uploadFileToDraft($filePath)
    {
        try {
            $fileName = basename($filePath);
            $uploadUrl = str_replace('/webservice/rest/server.php', '/webservice/upload.php', $this->apiUrl);
            
            // Fallback si apiUrl n'est pas standard
            if (!str_contains($uploadUrl, 'upload.php')) {
                // Essayer de deviner la racine
                $baseUrl = parse_url($this->apiUrl, PHP_URL_SCHEME) . '://' . parse_url($this->apiUrl, PHP_URL_HOST);
                if (parse_url($this->apiUrl, PHP_URL_PORT)) {
                    $baseUrl .= ':' . parse_url($this->apiUrl, PHP_URL_PORT);
                }
                $uploadUrl = $baseUrl . '/webservice/upload.php';
            }

            $response = Http::attach(
                'file_1', file_get_contents($filePath), $fileName
            )->post($uploadUrl, [
                'token' => $this->token,
                'filearea' => 'draft',
                'itemid' => 0
            ]);

            $data = $response->json();

            // La réponse est une liste de fichiers uploadés
            if (is_array($data) && isset($data[0]['itemid'])) {
                return $data[0]['itemid'];
            }
            
            Log::error("Erreur réponse upload Moodle: " . $response->body());
            return null;

        } catch (\Exception $e) {
            Log::error("Exception uploadFileToDraft: " . $e->getMessage());
            return null;
        }
    }
}