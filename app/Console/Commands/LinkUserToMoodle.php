<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\MoodleUserService;
use Illuminate\Console\Command;

class LinkUserToMoodle extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'moodle:link-user 
                            {--list : Afficher tous les utilisateurs Laravel et leur statut de liaison}
                            {--moodle-users : Afficher tous les utilisateurs Moodle disponibles}
                            {--user-id= : ID de l\'utilisateur Laravel à lier}
                            {--moodle-id= : ID Moodle à attribuer}
                            {--auto : Liaison automatique par correspondance d\'email}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Lier un utilisateur Laravel à un utilisateur Moodle';

    protected $moodleUserService;

    public function __construct(MoodleUserService $moodleUserService)
    {
        parent::__construct();
        $this->moodleUserService = $moodleUserService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Option: Afficher les utilisateurs Laravel
        if ($this->option('list')) {
            return $this->listLaravelUsers();
        }

        // Option: Afficher les utilisateurs Moodle
        if ($this->option('moodle-users')) {
            return $this->listMoodleUsers();
        }

        // Option: Liaison automatique
        if ($this->option('auto')) {
            return $this->autoLink();
        }

        // Liaison manuelle
        $userId = $this->option('user-id');
        $moodleId = $this->option('moodle-id');

        if (!$userId || !$moodleId) {
            $this->error('Veuillez spécifier --user-id et --moodle-id pour une liaison manuelle.');
            $this->info('Exemples d\'utilisation:');
            $this->line('  php artisan moodle:link-user --list                    # Voir les utilisateurs Laravel');
            $this->line('  php artisan moodle:link-user --moodle-users            # Voir les utilisateurs Moodle');
            $this->line('  php artisan moodle:link-user --auto                    # Liaison auto par email');
            $this->line('  php artisan moodle:link-user --user-id=8 --moodle-id=5 # Liaison manuelle');
            return 1;
        }

        return $this->manualLink($userId, $moodleId);
    }

    protected function listLaravelUsers()
    {
        $users = User::select('id', 'name', 'email', 'moodle_id')->get();

        $this->info('=== Utilisateurs Laravel ===');
        $headers = ['ID', 'Nom', 'Email', 'Moodle ID', 'Statut'];
        $rows = $users->map(function ($user) {
            return [
                $user->id,
                $user->name,
                $user->email,
                $user->moodle_id ?? '-',
                $user->moodle_id ? '✓ Lié' : '✗ Non lié'
            ];
        })->toArray();

        $this->table($headers, $rows);

        $linked = $users->whereNotNull('moodle_id')->count();
        $total = $users->count();
        $this->info("Total: {$total} utilisateurs, {$linked} liés à Moodle");

        return 0;
    }

    protected function listMoodleUsers()
    {
        $this->info('Récupération des utilisateurs Moodle...');
        
        try {
            $data = $this->moodleUserService->getUsers();
            
            if (!isset($data['users']) || empty($data['users'])) {
                $this->warn('Aucun utilisateur trouvé dans Moodle.');
                return 1;
            }

            $moodleUsers = $data['users'];
            $this->info('=== Utilisateurs Moodle ===');
            
            $headers = ['Moodle ID', 'Nom', 'Email', 'Lié à Laravel'];
            $rows = collect($moodleUsers)->map(function ($mUser) {
                $laravelUser = User::where('moodle_id', $mUser['id'])->first();
                return [
                    $mUser['id'],
                    $mUser['fullname'],
                    $mUser['email'],
                    $laravelUser ? "✓ User #{$laravelUser->id}" : '✗ Non'
                ];
            })->toArray();

            $this->table($headers, $rows);
            $this->info("Total: " . count($moodleUsers) . " utilisateurs Moodle");

            return 0;
        } catch (\Exception $e) {
            $this->error('Erreur API Moodle: ' . $e->getMessage());
            return 1;
        }
    }

    protected function autoLink()
    {
        $this->info('Liaison automatique par correspondance d\'email...');
        
        try {
            $data = $this->moodleUserService->getUsers();
            
            if (!isset($data['users']) || empty($data['users'])) {
                $this->warn('Aucun utilisateur Moodle trouvé.');
                return 1;
            }

            $linked = 0;
            $alreadyLinked = 0;
            $notFound = 0;

            foreach ($data['users'] as $moodleUser) {
                // Chercher un utilisateur Laravel avec le même email et sans moodle_id
                $laravelUser = User::where('email', $moodleUser['email'])
                    ->whereNull('moodle_id')
                    ->first();

                if ($laravelUser) {
                    $laravelUser->update(['moodle_id' => $moodleUser['id']]);
                    $this->line("✓ Lié: {$laravelUser->email} (Laravel #{$laravelUser->id}) -> Moodle #{$moodleUser['id']}");
                    $linked++;
                } else {
                    // Vérifier si déjà lié
                    $existingLink = User::where('moodle_id', $moodleUser['id'])->first();
                    if ($existingLink) {
                        $alreadyLinked++;
                    } else {
                        $notFound++;
                    }
                }
            }

            $this->newLine();
            $this->info("Résultat:");
            $this->line("  - Nouvelles liaisons: {$linked}");
            $this->line("  - Déjà liés: {$alreadyLinked}");
            $this->line("  - Utilisateurs Moodle sans correspondance Laravel: {$notFound}");

            return 0;
        } catch (\Exception $e) {
            $this->error('Erreur: ' . $e->getMessage());
            return 1;
        }
    }

    protected function manualLink($userId, $moodleId)
    {
        $user = User::find($userId);
        
        if (!$user) {
            $this->error("Utilisateur Laravel #{$userId} introuvable.");
            return 1;
        }

        // Vérifier que le moodle_id n'est pas déjà utilisé
        $existingUser = User::where('moodle_id', $moodleId)->where('id', '!=', $userId)->first();
        if ($existingUser) {
            $this->error("Le Moodle ID #{$moodleId} est déjà attribué à l'utilisateur #{$existingUser->id} ({$existingUser->email})");
            return 1;
        }

        // Vérifier que l'utilisateur Moodle existe
        try {
            $data = $this->moodleUserService->getUsers(['id' => $moodleId]);
            if (empty($data['users'])) {
                $this->warn("Attention: L'utilisateur Moodle #{$moodleId} n'a pas été trouvé via l'API.");
                if (!$this->confirm('Voulez-vous continuer quand même?')) {
                    return 1;
                }
            } else {
                $moodleUser = $data['users'][0];
                $this->info("Utilisateur Moodle trouvé: {$moodleUser['fullname']} ({$moodleUser['email']})");
            }
        } catch (\Exception $e) {
            $this->warn("Impossible de vérifier l'utilisateur Moodle: " . $e->getMessage());
        }

        $user->update(['moodle_id' => $moodleId]);
        
        $this->info("✓ Utilisateur lié avec succès!");
        $this->line("  Laravel: #{$user->id} ({$user->email})");
        $this->line("  Moodle ID: #{$moodleId}");

        return 0;
    }
}
