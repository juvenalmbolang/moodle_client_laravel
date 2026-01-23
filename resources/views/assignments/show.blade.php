@extends('layouts.app')

@section('content')
<div class="container mx-auto py-8 px-4 sm:px-6 lg:px-8">
    {{-- Breadcrumb / Context --}}
    @php
        // Resolve course from module->section->course if direct relationship fails
        $course = $module->course ?? ($module->section->course ?? null);
    @endphp
    <nav class="flex mb-4" aria-label="Breadcrumb">
        <ol class="inline-flex items-center space-x-1 md:space-x-3">
            <li class="inline-flex items-center">
                <a href="{{ route('dashboard') }}" class="text-sm font-medium text-gray-700 hover:text-blue-600 dark:text-gray-400 dark:hover:text-white">
                    Tableau de bord
                </a>
            </li>
            @if($course)
                <li>
                    <div class="flex items-center">
                        <i class="fas fa-chevron-right text-gray-400 mx-2 text-xs"></i>
                        <a href="{{ route('courses.show', $course->id) }}" class="text-sm font-medium text-gray-700 hover:text-blue-600 dark:text-gray-400 dark:hover:text-white">
                            {{ $course->fullname ?? $course->shortname }}
                        </a>
                    </div>
                </li>
            @endif
            <li aria-current="page">
                <div class="flex items-center">
                    <i class="fas fa-chevron-right text-gray-400 mx-2 text-xs"></i>
                    <span class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $module->name }}</span>
                </div>
            </li>
        </ol>
    </nav>

    <h1 class="text-3xl font-bold mb-6 text-gray-900 dark:text-gray-100">{{ $assignment->name ?? $module->name }}</h1>

    {{-- Instructions / Intro --}}
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6 mb-6">
        <h2 class="text-xl font-semibold mb-4 text-gray-800 dark:text-white">Instructions</h2>
        <div class="prose max-w-none dark:prose-invert text-gray-700 dark:text-gray-300">
            @if(isset($assignment->intro) && !empty($assignment->intro))
                {!! $assignment->intro !!}
            @elseif(isset($module->activity))
                {!! $module->activity !!}
            @else
                <p class="italic text-gray-500">Aucune instruction particulière.</p>
            @endif
        </div>

        {{-- Associated Files (Module level) --}}
        @if($module->pdf_url)
        <div class="mt-6 border-t pt-4 dark:border-gray-700">
            <h3 class="text-lg font-medium mb-3 text-gray-800 dark:text-white">Documents joints</h3>
            <div class="border rounded-lg p-4 flex items-center justify-between bg-gray-50 dark:bg-gray-700 max-w-md">
                <div class="flex items-center">
                    <i class="fas fa-file-pdf text-red-500 mr-3 text-2xl"></i>
                    <span class="text-gray-700 dark:text-gray-200 font-medium">{{ $module->pdf_filename ?? 'Fichier joint' }}</span>
                </div>
                <a href="{{ $module->pdf_url }}" target="_blank" class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 font-medium flex items-center">
                    <i class="fas fa-download mr-2"></i> Télécharger
                </a>
            </div>
        </div>
        @endif
    </div>

    {{-- STUDENT SECTION: Submission Status & Form --}}
    @if(!auth()->user()->hasRole('ROLE_TEACHER'))
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-2xl font-semibold mb-6 text-gray-800 dark:text-gray-100">État de la remise</h2>

            <div class="overflow-x-auto mb-8 border rounded-lg dark:border-gray-700">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700 bg-white dark:bg-gray-800">
                        <tr>
                            <th class="px-6 py-4 text-left text-sm font-medium text-gray-500 dark:text-gray-400 w-1/4">Statut de la remise</th>
                            <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">
                                @if($submission)
                                    <span class="px-3 py-1 rounded-full text-xs font-semibold
                                        {{ $submission->status === 'submitted' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' }}">
                                        {{ $submission->status === 'submitted' ? 'Remis pour évaluation' : 'Brouillon' }}
                                    </span>
                                @else
                                    <span class="text-gray-500 italic">Aucun travail remis</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th class="px-6 py-4 text-left text-sm font-medium text-gray-500 dark:text-gray-400">Statut de l'évaluation</th>
                            <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">
                                @if($submission && $submission->grade)
                                    <span class="font-bold text-gray-900 dark:text-white">{{ $submission->grade->grade ?? '-' }} / 100</span>
                                @else
                                    Non noté
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th class="px-6 py-4 text-left text-sm font-medium text-gray-500 dark:text-gray-400">Date de remise</th>
                            <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">
                                {{ isset($assignment->duedate) ? \Carbon\Carbon::parse($assignment->duedate)->format('l d F Y, H:i') : '-' }}
                            </td>
                        </tr>
                        @if($submission)
                        <tr>
                            <th class="px-6 py-4 text-left text-sm font-medium text-gray-500 dark:text-gray-400">Dernière modification</th>
                            <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">
                                {{ $submission->updated_at->format('l d F Y, H:i') }}
                            </td>
                        </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            {{-- Submission Form --}}
            @if(!$submission || ($submission->status !== 'submitted' && $submission->status !== 'graded'))
                <div class="border-t pt-6 dark:border-gray-700">
                    <h3 class="text-lg font-medium mb-4 text-gray-800 dark:text-gray-200">Ajouter un travail</h3>
                    
                    {{-- Form posts to the new route 'assignments.submit_work' --}}
                    <form action="{{ route('assignments.submit_work', $module->id) }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Texte en ligne</label>
                            <textarea name="content" rows="6" 
                                class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:bg-gray-700 dark:border-gray-600 dark:text-white"
                                placeholder="Rédigez votre réponse ici...">{{ old('content', $submission->content ?? '') }}</textarea>
                            @error('content')
                                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        
                        <div class="mb-6">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Fichiers (PDF, TXT, Max 5MB)</label>
                            <input type="file" name="file" 
                                class="block w-full text-sm text-gray-500
                                file:mr-4 file:py-2 file:px-4
                                file:rounded-md file:border-0
                                file:text-sm file:font-semibold
                                file:bg-blue-50 file:text-blue-700
                                hover:file:bg-blue-100 dark:file:bg-gray-700 dark:file:text-gray-300
                                ">
                            @error('file')
                                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex items-center justify-end">
                            <button type="submit" class="bg-blue-600 text-white px-6 py-2.5 rounded-lg hover:bg-blue-700 transition focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 shadow-sm font-medium">
                                <i class="fas fa-paper-plane mr-2"></i> Enregistrer le travail
                            </button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    @endif

    {{-- TEACHER SECTION --}}
    @if(auth()->user()->hasRole('ROLE_TEACHER'))
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6 mt-8">
        <h2 class="text-xl font-semibold mb-4 text-gray-800 dark:text-white">Espace Enseignant</h2>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            {{-- Compose Test --}}
            <div class="border rounded-lg p-4 dark:border-gray-700">
                <h3 class="text-lg font-medium mb-3 text-gray-800 dark:text-gray-200">Composer une épreuve</h3>
                <form action="{{ route('assignments.compose', $module) }}" method="POST">
                    @csrf
                    <div class="mb-4">
                        <label class="block text-gray-700 dark:text-gray-300 mb-2 text-sm">Instructions supplémentaires</label>
                        <textarea name="instructions" rows="3" class="w-full border rounded-lg p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></textarea>
                    </div>
                    <button type="submit" class="bg-blue-500 text-white px-4 py-2 rounded-lg hover:bg-blue-600 text-sm">
                        Créer l'épreuve
                    </button>
                </form>
            </div>
            
            {{-- Grade --}}
            <div class="border rounded-lg p-4 dark:border-gray-700">
                <h3 class="text-lg font-medium mb-3 text-gray-800 dark:text-gray-200">Attribuer une note (Test)</h3>
                <form action="{{ route('grades.create', $module) }}" method="POST">
                    @csrf
                    <div class="flex space-x-4 mb-4">
                        <div class="flex-1">
                            <label class="block text-gray-700 dark:text-gray-300 mb-2 text-sm">Note (0-100)</label>
                            <input type="number" name="grade" min="0" max="100" class="border rounded-lg p-2 w-full dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        </div>
                        <div class="flex-1">
                             <input type="hidden" name="submission_id" value="1"> <!-- Placeholder kept from original -->
                             <label class="block text-gray-700 dark:text-gray-300 mb-2 text-sm">&nbsp;</label>
                             <button type="submit" class="w-full bg-green-500 text-white px-4 py-2 rounded-lg hover:bg-green-600 text-sm">
                                Noter
                            </button>
                        </div>
                    </div>
                    <div class="mb-2">
                         <label class="block text-gray-700 dark:text-gray-300 mb-2 text-sm">Commentaire</label>
                         <textarea name="comment" rows="2" class="w-full border rounded-lg p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></textarea>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection