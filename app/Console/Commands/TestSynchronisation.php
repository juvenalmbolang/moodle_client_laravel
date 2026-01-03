<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Http\Controllers\SynchronisationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TestSynchronisation extends Command
{
    protected $signature = 'moodle:test-sync';
    protected $description = 'Test the full synchronisation process';

    public function handle()
    {
        $this->info('=== Testing Full Synchronisation Process ===');
        $this->newLine();

        try {
            $controller = app(SynchronisationController::class);
            $request = app(Request::class);

            $this->info('Starting synchronisation...');
            $response = $controller->synchronize($request);

            if ($response instanceof \Illuminate\Http\RedirectResponse) {
                // Get flash data
                $flash = session()->all();
                if (isset($flash['success'])) {
                    $this->info("✓ Synchronisation successful: {$flash['success']}");
                } elseif (isset($flash['error'])) {
                    $this->error("✗ Synchronisation failed: {$flash['error']}");
                } else {
                    $this->info("Synchronisation completed (redirect response)");
                }
            }

            $this->newLine();

            // Check database after sync
            $this->info('Checking database after synchronisation...');
            $courseCount = \App\Models\Course::count();
            $categoryCount = \App\Models\Category::count();
            $userCount = \App\Models\User::where('moodle_id', '!=', null)->count();
            $sectionCount = \App\Models\Section::count();

            $this->info("Courses in DB: {$courseCount}");
            $this->info("Categories in DB: {$categoryCount}");
            $this->info("Users with moodle_id: {$userCount}");
            $this->info("Sections in DB: {$sectionCount}");

            if ($courseCount > 0) {
                $this->newLine();
                $this->info('First 3 courses:');
                $courses = \App\Models\Course::take(3)->get();
                foreach ($courses as $course) {
                    $this->line("  - {$course->fullname} (moodle_id: {$course->moodle_id})");
                }
            }

            $this->newLine();
            $this->info('✓ Test completed!');

        } catch (\Exception $e) {
            $this->error("✗ Error during synchronisation: {$e->getMessage()}");
            $this->error("File: {$e->getFile()}:{$e->getLine()}");
            Log::error('Synchronisation test error: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }
}
