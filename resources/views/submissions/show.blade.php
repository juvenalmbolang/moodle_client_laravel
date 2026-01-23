@extends('layouts.app')

@section('content')
<div class="container mx-auto py-8">
    <nav class="flex mb-4" aria-label="Breadcrumb">
        <ol class="inline-flex items-center space-x-1 md:space-x-3">
            <li class="inline-flex items-center">
                <a href="{{ route('dashboard') }}" class="text-sm font-medium text-gray-700 hover:text-blue-600 dark:text-gray-400 dark:hover:text-white">
                    Tableau de bord
                </a>
            </li>
            <li>
                <div class="flex items-center">
                    <i class="fas fa-chevron-right text-gray-400 mx-2 text-xs"></i>
                    <a href="{{ route('assignments.index', ['view' => 'submissions']) }}" class="text-sm font-medium text-gray-700 hover:text-blue-600 dark:text-gray-400 dark:hover:text-white">
                        Soumissions
                    </a>
                </div>
            </li>
            <li aria-current="page">
                <div class="flex items-center">
                    <i class="fas fa-chevron-right text-gray-400 mx-2 text-xs"></i>
                    <span class="text-sm font-medium text-gray-500 dark:text-gray-400">Détail #{{ $submission->id }}</span>
                </div>
            </li>
        </ol>
    </nav>

    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-lg overflow-hidden">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white mb-2">
                Détail de la soumission
            </h1>
            <p class="text-gray-600 dark:text-gray-300">
                Devoir : <strong>{{ $submission->assignment->name }}</strong>
            </p>
            <p class="text-gray-600 dark:text-gray-300">
                Étudiant : <strong>{{ $submission->user->name ?? 'Inconnu' }}</strong>
            </p>
        </div>

        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">
            {{-- Contenu de la soumission --}}
            <div>
                <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-white">Travail rendu</h3>
                
                @if($submission->content)
                    <div class="bg-gray-50 dark:bg-gray-700 p-4 rounded-lg mb-4">
                        <h4 class="text-sm font-bold text-gray-500 uppercase mb-2">Texte en ligne</h4>
                        <div class="prose dark:prose-invert text-gray-800 dark:text-gray-200 whitespace-pre-line">
                            {{ $submission->content }}
                        </div>
                    </div>
                @endif

                @if($submission->file_path)
                    <div class="bg-gray-50 dark:bg-gray-700 p-4 rounded-lg">
                        <h4 class="text-sm font-bold text-gray-500 uppercase mb-2">Fichier joint</h4>
                        <a href="{{ Storage::url($submission->file_path) }}" target="_blank" class="flex items-center text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300">
                            <i class="fas fa-paperclip mr-2"></i>
                            Voir le fichier
                        </a>
                    </div>
                @endif
                
                <div class="mt-4 text-sm text-gray-500 dark:text-gray-400">
                    Remis le {{ $submission->created_at->format('d/m/Y à H:i') }}
                </div>
            </div>

            {{-- Zone de correction (Visible pour les profs) --}}
            @if(auth()->user()->hasRole('ROLE_TEACHER'))
            <div class="border-l pl-6 dark:border-gray-700">
                <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-white">Évaluation</h3>
                
                <form action="{{ route('submissions.grade', $submission->id) }}" method="POST">
                    @csrf
                    <div class="mb-4">
                        <label class="block text-gray-700 dark:text-gray-300 mb-2 font-medium">Note / 100</label>
                        <input type="number" name="grade" min="0" max="100" 
                               value="{{ $submission->grade->grade ?? '' }}"
                               class="w-full border rounded-lg p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <div class="mb-4">
                         <label class="block text-gray-700 dark:text-gray-300 mb-2 font-medium">Feedback (Commentaire)</label>
                         <textarea name="comment" rows="4" 
                                   class="w-full border rounded-lg p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white focus:ring-blue-500 focus:border-blue-500">{{ $submission->grade->feedback ?? '' }}</textarea>
                    </div>

                    <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition w-full">
                        <i class="fas fa-check mr-2"></i> Enregistrer la note
                    </button>
                </form>
            </div>
            @else
            {{-- Vue étudiant de la note --}}
            <div class="border-l pl-6 dark:border-gray-700">
                <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-white">Résultat</h3>
                @if($submission->grade)
                    <div class="bg-green-50 dark:bg-green-900/30 p-4 rounded-lg border border-green-200 dark:border-green-800">
                        <div class="text-3xl font-bold text-green-700 dark:text-green-400 mb-2">
                            {{ $submission->grade->grade }} / 100
                        </div>
                        @if($submission->grade->feedback)
                            <div class="text-gray-700 dark:text-gray-300 mt-2">
                                <strong>Commentaire :</strong><br>
                                {{ $submission->grade->feedback }}
                            </div>
                        @endif
                    </div>
                @else
                    <div class="text-gray-500 italic">
                        Pas encore corrigé.
                    </div>
                @endif
            </div>
            @endif
        </div>
    </div>
</div>
@endsection