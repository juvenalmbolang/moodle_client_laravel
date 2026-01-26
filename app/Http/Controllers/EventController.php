<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\MoodleEventService;
use Illuminate\Http\Request;

class EventController extends Controller
{
    protected $moodleEventService;

    public function __construct(MoodleEventService $moodleEventService)
    {
        $this->moodleEventService = $moodleEventService;
    }

    public function index()
    {
        try {
            $localEvents = Event::all()->map(function ($event) {
                return [
                    'id' => $event->id,
                    'title' => $event->title,
                    'date' => $event->date ? $event->date->toIso8601String() : null, // Uniformisation ISO 8601
                    'type' => 'event'
                ];
            });

            // Récupérer les assignments qui ont une date d'échéance
            // On vérifie les assignments avec duedate non null
            $assignments = \App\Models\Assignment::whereNotNull('duedate')
                ->get()
                ->map(function ($assignment) {
                    return [
                        'id' => $assignment->id,
                        'title' => $assignment->name,
                        'date' => $assignment->duedate->toIso8601String(), // Uniformisation ISO 8601
                        'course_id' => $assignment->course_id, // Ajout du course_id pour le filtrage
                        'type' => 'assignment'
                    ];
                });

            // Fusionner les événements locaux et les assignments
            $allEvents = $localEvents->concat($assignments)->values();

            \Illuminate\Support\Facades\Log::info('EventController index: Sent ' . $allEvents->count() . ' events.');

            return response()->json($allEvents);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('EventController index error: ' . $e->getMessage());
            return response()->json([], 500);
        }
    }

    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'title' => 'required|string|max:255',
            'date' => 'required|date',
            'type' => 'required|in:utilisateur,cours,categorie,site',
            'course_id' => 'nullable|exists:courses,id',
            'category_id' => 'nullable|exists:categories,id',
        ]);

        $event = Event::create([
            'title' => $validatedData['title'],
            'date' => $validatedData['date'],
            'type' => $validatedData['type'],
            'course_id' => $validatedData['type'] === 'cours' ? $request->course_id : null,
            'category_id' => $validatedData['type'] === 'categorie' ? $request->category_id : null,
        ]);

        // Synchroniser avec Moodle
        try {
            $moodleResult = $this->moodleEventService->createEventInMoodle($event);
            if ($moodleResult) {
                \Illuminate\Support\Facades\Log::info("Événement créé dans Moodle avec succès : {$event->id}");
            } else {
                \Illuminate\Support\Facades\Log::error("Échec de la création de l'événement dans Moodle : {$event->id}");
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Erreur lors de l'envoi de l'événement vers Moodle : " . $e->getMessage());
        }

        return response()->json($event, 201);
    }

    public function destroy($id)
    {
        $event = Event::findOrFail($id);
        $event->delete();

        return response()->json(['message' => 'Event deleted']);
    }

    public function getMoodleEvents()
    {
        $events = $this->moodleEventService->getAllEvents();
        return response()->json($events);
    }
}
