<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\MoodleCourseService;
use App\Services\MoodleCategoryService;
use App\Services\MoodleSectionService;
use App\Models\Category;
use App\Models\Course;

class DebugSynchronisation extends Command
{
    protected $signature = 'moodle:debug-sync';
    protected $description = 'Debug the synchronisation process step by step';

    public function handle()
    {
        $this->info('=== Debugging Synchronisation Process ===');
        $this->newLine();

        $courseService = app(MoodleCourseService::class);
        $categoryService = app(MoodleCategoryService::class);
        $sectionService = app(MoodleSectionService::class);

        // Step 1: Get all courses
        $this->info('Step 1: Fetching all courses from Moodle...');
        try {
            $moodleCourses = $courseService->getAllCourses();
            $this->line("Type of response: " . gettype($moodleCourses));
            $this->line("Number of courses: " . count($moodleCourses));
            
            if (is_array($moodleCourses) && !empty($moodleCourses)) {
                $this->line("\nFirst course structure:");
                $firstCourse = reset($moodleCourses);
                $this->table(['Key', 'Value'], array_map(fn($k, $v) => [$k, is_array($v) ? 'Array' : $v], 
                    array_keys($firstCourse), $firstCourse));
                
                // Check if we can extract the ID
                if (isset($firstCourse['id'])) {
                    $this->line("\n✓ Course ID found: {$firstCourse['id']}");
                } else {
                    $this->error("✗ Course ID not found in response!");
                }
            }
        } catch (\Exception $e) {
            $this->error("Error: {$e->getMessage()}");
        }

        $this->newLine();

        // Step 2: Check categories
        $this->info('Step 2: Fetching categories from Moodle...');
        try {
            $moodleCategories = $categoryService->getToutesCategories();
            $this->line("Type of response: " . gettype($moodleCategories));
            
            if (is_array($moodleCategories)) {
                $this->line("Number of categories: " . count($moodleCategories));
                if (!empty($moodleCategories)) {
                    if (isset($moodleCategories[0]['errorcode'])) {
                        $this->error("API Error: " . $moodleCategories[0]['message']);
                    } else {
                        $this->line("\nFirst category:");
                        $this->table(['Key', 'Value'], array_map(fn($k, $v) => [$k, is_array($v) ? 'Array' : $v], 
                            array_keys($moodleCategories[0]), $moodleCategories[0]));
                    }
                }
            }
        } catch (\Exception $e) {
            $this->error("Error: {$e->getMessage()}");
        }

        $this->newLine();

        // Step 3: Check local database
        $this->info('Step 3: Checking local database...');
        $localCourses = Course::count();
        $localCategories = Category::count();
        $this->line("Local courses in DB: {$localCourses}");
        $this->line("Local categories in DB: {$localCategories}");

        if ($localCourses > 0) {
            $this->line("\nFirst local course:");
            $course = Course::first();
            $this->table(['Field', 'Value'], [
                ['ID', $course->id],
                ['Name', $course->fullname],
                ['Moodle ID', $course->moodle_id],
                ['Category ID', $course->category_id],
            ]);
        }

        $this->newLine();

        // Step 4: Test section retrieval
        if (!empty($moodleCourses) && isset($moodleCourses[0]['id'])) {
            $courseId = $moodleCourses[0]['id'];
            $this->info("Step 4: Testing section retrieval for course ID {$courseId}...");
            try {
                $sections = $sectionService->listerSectionsCours($courseId);
                $this->line("Type of response: " . gettype($sections));
                $this->line("Number of sections: " . count($sections));
                
                if (is_array($sections) && !empty($sections)) {
                    $this->line("\nFirst section:");
                    $firstSection = reset($sections);
                    if (is_array($firstSection)) {
                        $this->table(['Key', 'Value'], array_map(fn($k, $v) => [$k, is_array($v) ? 'Array (' . count($v) . ')' : $v], 
                            array_keys($firstSection), $firstSection));
                    } else {
                        $this->line("Section is not an array: " . gettype($firstSection));
                    }
                }
            } catch (\Exception $e) {
                $this->error("Error: {$e->getMessage()}");
            }
        }

        $this->newLine();
        $this->info('✓ Debug completed!');
    }
}
