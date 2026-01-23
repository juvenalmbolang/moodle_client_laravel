@extends('layouts.app')

@section('content')
<div class="py-12 bg-gray-100 dark:bg-gray-900 min-h-screen">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white dark:bg-gray-800 shadow-lg rounded-lg">
            <!-- Barre de navigation horizontale -->
            <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                <div class="flex justify-center space-x-6">
                    <a href="{{ route('assignments.index', ['view' => 'assignments']) }}"
                       class="text-lg font-medium px-4 py-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition 
                              {{ request('view') === 'assignments' ? 'text-blue-600 dark:text-blue-400 border-b-2 border-blue-600 dark:border-blue-400' : 'text-gray-600 dark:text-gray-400' }}">
                        <i class="fas fa-file-alt mr-2"></i> Énoncés
                    </a>
                    <a href="{{ route('assignments.index', ['view' => 'submissions']) }}"
                       class="text-lg font-medium px-4 py-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition 
                              {{ request('view') === 'submissions' ? 'text-blue-600 dark:text-blue-400 border-b-2 border-blue-600 dark:border-blue-400' : 'text-gray-600 dark:text-gray-400' }}">
                        <i class="fas fa-paper-plane mr-2"></i> Soumissions
                    </a>
                </div>
            </div>

            <!-- Bouton Retour -->
            <div class="p-6">
                    <a href="{{ url()->previous() }}" 
                    class="text-blue-500 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium mb-4 inline-block">
                        <i class="fas fa-arrow-left mr-1"></i> Retour
                    </a>
                </div>

            <!-- Contenu principal -->
            <div class="p-6">
                @if(request('view') === 'submissions')
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-xl font-bold text-gray-800 dark:text-gray-100">Liste des Soumissions</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
                            <thead class="bg-gray-50 dark:bg-gray-700/50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">#</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">Étudiant</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">Évaluation</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">Statut</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">Note</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($submissions as $submission)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                        <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">{{ $submission->id }}</td>
                                        <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">
                                            {{ $submission->user->name ?? ($submission->student->name ?? 'Étudiant inconnu') }}
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">
                                            {{ $submission->assignment->name ?? 'Devoir supprimé' }}
                                        </td>
                                        <td class="px-6 py-4 text-sm">
                                            <span class="px-2 py-1 text-xs font-medium rounded-lg
                                                {{ $submission->status === 'submitted'|| $submission->status === 'corrected' ? 'bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400' : 'bg-yellow-100 dark:bg-yellow-900/30 text-yellow-700 dark:text-yellow-400' }}">
                                                {{ ucfirst($submission->status) }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">{{ $submission->grade->grade ?? 'Non corrigée' }}</td>
                                        <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">
                                            <a href="{{ route('submissions.show', $submission->id) }}" 
                                               class="text-blue-500 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">
                                                <i class="fas fa-eye mr-1"></i> Voir
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    @if(auth()->user()->hasRole('ROLE_TEACHER'))
                        <div class="flex justify-between items-center mb-6">
                            <h3 class="text-xl font-bold text-gray-800 dark:text-gray-100">Liste des Énoncés</h3>
                            <a href="{{ route('assignments.create') }}" 
                            class="bg-blue-500 dark:bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-600 dark:hover:bg-blue-700 transition">
                                <i class="fas fa-plus mr-1"></i> Nouvel Énoncé
                            </a>
                        </div>
                    @endif


                    <div class="overflow-x-auto">
                        <table class="min-w-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
                            <thead class="bg-gray-50 dark:bg-gray-700/50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">#</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">Nom</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">Module</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">Date Limite</th>
                                    <th class="px-6 py-3 text-left text-sm font-semibold text-gray-600 dark:text-gray-300">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($assignments as $assignment)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                        <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">{{ $assignment->id }}</td>
                                        <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">{{ $assignment->name }}</td>
                                        <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">
                                            @if($assignment->module)
                                                {{ $assignment->module->name }}
                                            @elseif($assignment->course)
                                                <span class="text-gray-500 dark:text-gray-400 italic">{{ $assignment->course->shortname }}</span>
                                            @else
                                                <span class="text-gray-400 dark:text-gray-500">—</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">
                                            @if($assignment->duedate)
                                                {{ \Carbon\Carbon::parse($assignment->duedate)->format('d/m/Y') }}
                                            @else
                                                <span class="text-gray-400 dark:text-gray-500">Non définie</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-800 dark:text-gray-200">
                                            @php
                                                // Determine the ID to pass to show (needs Module ID)
                                                $linkId = $assignment->module_id ?? $assignment->id;
                                            @endphp
                                            <a href="{{ route('assignments.show', $linkId) }}" 
                                               class="text-blue-500 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">
                                                <i class="fas fa-eye mr-1"></i> Voir
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
