<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Event;
use Illuminate\Support\Facades\Auth;

class MoodleEventService
{
    protected string $apiUrl;
    protected string $token;
    protected array $defaultParams;

    public function __construct()
    {
        $this->apiUrl = config('moodle.api_url');
        $this->token = config('moodle.api_token');
        $this->defaultParams = [
            'wstoken' => $this->token,
            'moodlewsrestformat' => 'json'
        ];
    }

    public function getAllEvents(): array
    {
        try {
            $params = array_merge($this->defaultParams, [
                'wsfunction' => 'core_calendar_get_calendar_events'
            ]);
            $response = Http::get($this->apiUrl, $params);
            $data = $response->json();

            if (isset($data['errorcode']) || isset($data['exception'])) {
                Log::error('Moodle API Error (getAllEvents): ' . $data['message']);
                return [];
            }
            return $data;
        } catch (\Exception $e) {
            Log::error('Moodle API Error (getAllEvents): ' . $e->getMessage());
            return [];
        }
    }


    public function createEventInMoodle(Event $event)
    {
        return $this->createEvent($event);
    }


    public function createEvent(Event $event)
    {
        try {
            $type = match ($event->type) { // English version to correspond to Moodle API
                'utilisateur' => 'user',
                'cours' => 'course',
                'categorie' => 'category',
                default => 'user',
            };

            $timestart = $event->date ? $event->date->timestamp : time();

            // Build params with flat array format for Moodle API compatibility
            $params = [
                'wstoken' => $this->token,
                'wsfunction' => 'core_calendar_create_calendar_events',
                'moodlewsrestformat' => 'json',
                'events[0][name]' => $event->title,
                'events[0][description]' => '',
                'events[0][format]' => 1, // HTML format
                'events[0][eventtype]' => $type,
                'events[0][timestart]' => $timestart,
                'events[0][timeduration]' => 0,
                'events[0][visible]' => 1,
                'events[0][sequence]' => 1,
            ];

            if ($type === 'course') {
                $course = \App\Models\Course::find($event->course_id);
                if ($course && $course->moodle_id) {
                    $params['events[0][courseid]'] = $course->moodle_id;
                } else {
                    Log::warning("Event creation skipped: Course ID {$event->course_id} not found or missing Moodle ID.");
                    return false;
                }
            } else if ($type === 'category') {
                $category = \App\Models\Category::find($event->category_id);
                if ($category && $category->moodle_id) {
                    $params['events[0][categoryid]'] = $category->moodle_id;
                } else {
                    Log::warning("Event creation skipped: Category ID {$event->category_id} not found or missing Moodle ID.");
                    return false;
                }
            }
            
            // For user events, Moodle usually uses the token's user unless userid is specified

            Log::info('Moodle API Request (createEvent): ' . json_encode($params));

            $response = Http::asForm()->post($this->apiUrl, $params);
            $data = $response->json();

            Log::info('Moodle API Response (createEvent): ' . json_encode($data));

            if (isset($data['errorcode']) || isset($data['exception'])) {
                Log::error('Moodle API Error (createEvent): ' . json_encode($data));
                return false;
            }

            // Check if events were created successfully
            if (isset($data['events']) && count($data['events']) > 0) {
                Log::info("Événement créé dans Moodle avec ID: " . $data['events'][0]['id']);
                return true;
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Moodle API Error (createEvent): ' . $e->getMessage());
            return false;
        }
    }

    public function isServerAvailable(): bool
    {
        try {
            $response = Http::get($this->apiUrl, [
                'wstoken' => $this->token,
                'wsfunction' => 'core_webservice_get_site_info',
                'moodlewsrestformat' => 'json'
            ]);

            if ($response->successful()) {
                return true;
            } else {
                Log::error('Moodle API Error (isServerAvailable): ' . $response->body());
                return false;
            }
        } catch (\Exception $e) {
            Log::error('Moodle API Error (isServerAvailable): ' . $e->getMessage());
            return false;
        }
    }
}
