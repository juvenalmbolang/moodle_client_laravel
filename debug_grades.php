<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$apiUrl = config('moodle.api_url');
$token = config('moodle.api_token');

// Tester avec l'assignment Zougoulou (moodle_id = 14)
$assignmentId = 14;

echo "=== TEST RÉCUPÉRATION NOTES MOODLE ===\n\n";

$response = Illuminate\Support\Facades\Http::get($apiUrl, [
    'wstoken' => $token,
    'wsfunction' => 'mod_assign_get_grades',
    'moodlewsrestformat' => 'json',
    'assignmentids[0]' => $assignmentId,
]);

$result = $response->json();

echo "Assignment ID: $assignmentId (Zougoulou)\n\n";

if (isset($result['assignments'])) {
    foreach ($result['assignments'] as $assignment) {
        echo "Assignment Moodle ID: " . $assignment['assignmentid'] . "\n";
        echo "Grades:\n";
        
        if (empty($assignment['grades'])) {
            echo "  (Aucune note trouvée)\n";
        } else {
            foreach ($assignment['grades'] as $grade) {
                echo "  - User Moodle ID: " . $grade['userid'] . "\n";
                echo "    Grade: " . $grade['grade'] . "\n";
                echo "    Grader: " . ($grade['grader'] ?? 'N/A') . "\n";
                echo "    ---\n";
            }
        }
    }
} else {
    echo "Erreur: " . json_encode($result, JSON_PRETTY_PRINT) . "\n";
}

echo "\n=== CORRESPONDANCE USERS ===\n";
$users = App\Models\User::whereNotNull('moodle_id')->get(['id', 'moodle_id', 'email', 'name']);
foreach ($users as $user) {
    echo "Laravel ID {$user->id} = Moodle ID {$user->moodle_id} ({$user->email})\n";
}
