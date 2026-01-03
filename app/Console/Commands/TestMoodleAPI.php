<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TestMoodleAPI extends Command
{
    protected $signature = 'moodle:test-api';
    protected $description = 'Test the Moodle API connection and retrieve courses';

    public function handle()
    {
        $apiUrl = config('moodle.api_url');
        $token = config('moodle.api_token');

        $this->info('Testing Moodle API Connection...');
        $this->line("API URL: {$apiUrl}");
        $this->line("Token: " . substr($token, 0, 10) . '...');
        $this->newLine();

        // Test 1: Get Site Info
        $this->info('Test 1: Getting site info...');
        try {
            $response = Http::get($apiUrl, [
                'wstoken' => $token,
                'wsfunction' => 'core_webservice_get_site_info',
                'moodlewsrestformat' => 'json'
            ]);

            if ($response->successful()) {
                $data = $response->json();
                if (isset($data['errorcode'])) {
                    $this->error("API Error: {$data['message']}");
                } else {
                    $this->line("✓ Site Info retrieved successfully");
                    $this->line("Site name: {$data['sitename']}");
                }
            } else {
                $this->error("HTTP Error: {$response->status()}");
            }
        } catch (\Exception $e) {
            $this->error("Exception: {$e->getMessage()}");
        }

        $this->newLine();

        // Test 2: Get All Courses
        $this->info('Test 2: Getting all courses...');
        try {
            $response = Http::get($apiUrl, [
                'wstoken' => $token,
                'wsfunction' => 'core_course_get_courses',
                'moodlewsrestformat' => 'json'
            ]);

            if ($response->successful()) {
                $data = $response->json();
                if (isset($data['errorcode'])) {
                    $this->error("API Error: {$data['message']}");
                } else {
                    $this->line("✓ Courses retrieved successfully");
                    $this->line("Number of courses: " . count($data));
                    
                    if (!empty($data)) {
                        $this->line("\nFirst 3 courses:");
                        foreach (array_slice($data, 0, 3) as $course) {
                            $this->line("  - ID: {$course['id']}, Name: {$course['fullname']}");
                        }
                    }
                }
            } else {
                $this->error("HTTP Error: {$response->status()}");
                $this->error("Response: {$response->body()}");
            }
        } catch (\Exception $e) {
            $this->error("Exception: {$e->getMessage()}");
        }

        $this->newLine();

        // Test 3: Get Categories
        $this->info('Test 3: Getting categories...');
        try {
            $response = Http::get($apiUrl, [
                'wstoken' => $token,
                'wsfunction' => 'core_course_get_categories',
                'moodlewsrestformat' => 'json'
            ]);

            if ($response->successful()) {
                $data = $response->json();
                if (isset($data['errorcode'])) {
                    $this->error("API Error: {$data['message']}");
                } else {
                    $this->line("✓ Categories retrieved successfully");
                    $this->line("Number of categories: " . count($data));
                    
                    if (!empty($data)) {
                        $this->line("\nFirst 3 categories:");
                        foreach (array_slice($data, 0, 3) as $category) {
                            $this->line("  - ID: {$category['id']}, Name: {$category['name']}");
                        }
                    }
                }
            } else {
                $this->error("HTTP Error: {$response->status()}");
                $this->error("Response: {$response->body()}");
            }
        } catch (\Exception $e) {
            $this->error("Exception: {$e->getMessage()}");
        }

        $this->newLine();
        $this->info('✓ API tests completed!');
    }
}
