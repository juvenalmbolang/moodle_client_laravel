@extends('layouts.app')

@section('title', 'Tableau de bord')

@section('content')
<div class="bg-gray-50 dark:bg-gray-900 min-h-screen">
    <div class="container max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">

        <!-- En-tête de la page -->
        <header class="mb-10 flex justify-between items-center">
            <div>
                <h1 class="text-4xl md:text-5xl font-extrabold text-gray-900 dark:text-gray-100 tracking-tight">
                    Tableau de bord
                </h1>
                <p class="mt-2 text-lg text-gray-600 dark:text-gray-400">Votre centre de contrôle pour les activités et événements.</p>
            </div>
            
            <!-- Bouton de synchronisation -->
            <form action="{{ route('synchronisation') }}" method="POST" class="flex items-center gap-2">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 px-6 py-3 bg-indigo-600 text-white font-semibold rounded-lg hover:bg-indigo-700 transition-colors duration-200 shadow-md" title="Synchroniser les données avec Moodle">
                    <i class="fas fa-sync-alt"></i>
                    <span>Synchroniser</span>
                </button>
            </form>
        </header>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">

            <!-- Colonne de gauche : Chronologie -->
            <div class="lg:col-span-1 space-y-8">
                <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                    <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-6">Chronologie des activités</h2>

                    <!-- Filtres -->
                    <div class="space-y-4 mb-8">
                        <div>
                            <label for="timeline-filter" class="text-sm font-medium text-gray-500 dark:text-gray-400">Échéance</label>
                            <select id="timeline-filter" onchange="window.location.href='?filter='+this.value+'&sort={{ request('sort', 'dates') }}'" class="mt-1 block w-full rounded-lg border-gray-300 dark:border-gray-600 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:bg-gray-700 dark:text-gray-200">
                                <optgroup label="Général">
                                    <option value="all" {{ request('filter') == 'all' ? 'selected' : '' }}>Toutes (à venir)</option>
                                    <option value="overdue" {{ request('filter') == 'overdue' ? 'selected' : '' }}>En retard</option>
                                </optgroup>
                                <optgroup label="Prochains jours">
                                    <option value="7d" {{ request('filter') == '7d' ? 'selected' : '' }}>7 jours</option>
                                    <option value="30d" {{ request('filter') == '30d' ? 'selected' : '' }}>30 jours</option>
                                </optgroup>
                            </select>
                        </div>
                        <div>
                            <label for="timeline-sort" class="text-sm font-medium text-gray-500 dark:text-gray-400">Trier par</label>
                            <select id="timeline-sort" onchange="window.location.href='?filter={{ request('filter', 'all') }}&sort='+this.value" class="mt-1 block w-full rounded-lg border-gray-300 dark:border-gray-600 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:bg-gray-700 dark:text-gray-200">
                                <option value="dates" {{ request('sort') == 'dates' ? 'selected' : '' }}>Dates</option>
                                <option value="courses" {{ request('sort') == 'courses' ? 'selected' : '' }}>Cours</option>
                            </select>
                        </div>
                    </div>

                    <!-- Liste des activités -->
                    @if(isset($assignments) && $assignments->count() > 0)
                        <div class="space-y-4 mt-6">
                            @foreach($assignments as $assignment)
                                @php
                                    $isOverdue = $assignment->duedate < now();
                                    $statusColor = $isOverdue ? 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300';
                                    $icon = $isOverdue ? 'fa-exclamation-triangle' : 'fa-clock';
                                    $statusText = $isOverdue ? 'En retard' : 'À venir';
                                @endphp
                                <div class="flex items-start p-4 rounded-xl border border-gray-100 dark:border-gray-700 hover:shadow-md transition-shadow duration-200 {{ $isOverdue ? 'bg-red-50 dark:bg-red-900/10' : 'bg-white dark:bg-gray-800' }}">
                                    <div class="flex-shrink-0">
                                        <div class="w-10 h-10 rounded-lg flex items-center justify-center {{ $statusColor }}">
                                            <i class="fas {{ $icon }}"></i>
                                        </div>
                                    </div>
                                    <div class="ml-4 flex-1 min-w-0">
                                        <h4 class="text-sm font-bold text-gray-900 dark:text-gray-100 truncate" title="{{ $assignment->name }}">
                                            {{ $assignment->name }}
                                        </h4>
                                        <div class="flex items-center mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            <i class="far fa-calendar-alt mr-1.5"></i>
                                            <span>Le {{ $assignment->duedate->format('d/m/Y à H:i') }}</span>
                                        </div>
                                    </div>
                                    <div class="ml-2 flex-shrink-0">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusColor }}">
                                            {{ $statusText }}
                                        </span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <!-- État vide -->
                        <div class="flex flex-col gap-4 justify-center items-center border-t border-gray-200 dark:border-gray-700 mt-8 py-12 text-gray-400 dark:text-gray-500 text-center">
                            <i class="far fa-calendar-check text-6xl text-gray-300 dark:text-gray-600"></i>
                            <span class="text-lg font-medium">Aucune activité à venir</span>
                            <p class="text-sm">Les devoirs et dates limites apparaîtront ici.</p>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Colonne de droite : Calendrier -->
            <div class="lg:col-span-2 bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
                    <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Calendrier</h2>
                    <div class="flex items-center gap-4">
                        <select id="course-category" class="rounded-lg border-gray-300 dark:border-gray-600 shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500 dark:bg-gray-700 dark:text-gray-200">
                            <option value="all">Tous les cours</option>
                            @foreach ($courses as $course)
                                <option value="{{ $course->id }}">{{ $course->fullname }}</option>
                            @endforeach
                        </select>
                        <button id="openModalBtn" class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 text-white font-semibold text-sm rounded-lg hover:bg-indigo-700 transition-colors shadow-sm">
                            <i class="fas fa-plus"></i>
                            Nouvel événement
                        </button>
                    </div>
                </div>

                <!-- Calendrier -->
                <div class="select-none">
                    <div class="flex items-center justify-between px-4 py-3 bg-gray-100 dark:bg-gray-700 rounded-t-lg">
                        <button id="prevMonth" class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"><i class="fas fa-chevron-left text-gray-600 dark:text-gray-300"></i></button>
                        <h2 id="currentMonth" class="text-lg font-bold text-gray-800 dark:text-gray-200"></h2>
                        <button id="nextMonth" class="p-2 rounded-full hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"><i class="fas fa-chevron-right text-gray-600 dark:text-gray-300"></i></button>
                    </div>
                    <div class="grid grid-cols-7 text-center text-sm font-medium text-gray-500 dark:text-gray-400 border-l border-r border-gray-200 dark:border-gray-700">
                        <div class="py-2">Lun</div><div class="py-2">Mar</div><div class="py-2">Mer</div><div class="py-2">Jeu</div><div class="py-2">Ven</div><div class="py-2">Sam</div><div class="py-2">Dim</div>
                    </div>
                    <div class="grid grid-cols-7 h-[500px] text-sm" id="calendar">
                        <!-- Les jours du calendrier seront injectés ici par JS -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal pour créer un événement -->
    <div id="eventModal" class="fixed inset-0 bg-black bg-opacity-60 backdrop-blur-sm flex items-center justify-center hidden z-50 p-4">
        <div id="modalContent" class="bg-white dark:bg-gray-800 p-8 rounded-2xl shadow-2xl w-full max-w-md transform transition-all opacity-0 -translate-y-4 border dark:border-gray-700">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-xl font-bold text-gray-900 dark:text-gray-100">Créer un nouvel événement</h2>
                <button id="closeModalBtn" class="text-gray-400 hover:text-gray-700 dark:hover:text-gray-300 transition-colors"><i class="fas fa-times fa-lg"></i></button>
            </div>
            <form id="eventForm" class="space-y-4">
                @csrf
                <div>
                    <label for="title" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Titre</label>
                    <input type="text" id="title" name="title" required class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 shadow-sm focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-gray-200">
                </div>
                <div>
                    <label for="date" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Date & Heure</label>
                    <input type="datetime-local" id="date" name="date" required class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 shadow-sm focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-gray-200">
                </div>
                <div>
                    <label for="type" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Type</label>
                    <select id="type" name="type" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 shadow-sm focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-gray-200">
                        <option value="utilisateur" selected>Utilisateur</option>
                        <option value="cours">Cours</option>
                        <option value="categorie">Catégorie</option>
                        <option value="site">Site</option>
                    </select>
                </div>
                <div id="courseField" style="display: none;">
                    <label for="course_id" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Cours</label>
                    <select id="course_id" name="course_id" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 shadow-sm focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-gray-200">
                        @foreach ($courses as $course) <option value="{{ $course->id }}">{{ $course->fullname }}</option> @endforeach
                    </select>
                </div>
                <div id="categoryField" style="display: none;">
                    <label for="category_id" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Catégorie</label>
                    <select id="category_id" name="category_id" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 shadow-sm focus:ring-indigo-500 focus:border-indigo-500 dark:bg-gray-700 dark:text-gray-200">
                        @foreach ($categories as $category) <option value="{{ $category->id }}">{{ $category->name }}</option> @endforeach
                    </select>
                </div>
                <div class="pt-4 flex justify-end">
                    <button type="submit" class="w-full bg-indigo-600 text-white py-2 px-4 rounded-lg font-semibold hover:bg-indigo-700 transition-colors">
                        Enregistrer l'événement
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
console.log('Dashboard script loaded'); // Test initial
document.addEventListener('DOMContentLoaded', function () {
    console.log('DOM loaded'); // Vérifier que le DOM est chargé
    // ===================================
    // == Éléments du DOM et État Initial ==
    // ===================================
    const calendarEl = document.getElementById('calendar');
    const currentMonthEl = document.getElementById('currentMonth');
    const prevMonthBtn = document.getElementById('prevMonth');
    const nextMonthBtn = document.getElementById('nextMonth');
    const openModalBtn = document.getElementById('openModalBtn');
    const closeModalBtn = document.getElementById('closeModalBtn');
    const eventModal = document.getElementById('eventModal');
    const modalContent = document.getElementById('modalContent');
    const eventForm = document.getElementById('eventForm');
    const typeSelect = document.getElementById('type');
    const courseCategorySelect = document.getElementById('course-category');

    let state = {
        date: new Date(),
        events: [],
        allEvents: [], // Garder tous les événements
        selectedCourse: 'all' // Filtre de cours actif
    };

    // ===================================
    // == Fonctions Principales         ==
    // ===================================

    /**
     * Affiche une notification non-bloquante
     * @param {string} message - Le message à afficher
     * @param {string} type - 'success' (vert) ou 'error' (rouge)
     */
    function showNotification(message, type = 'success') {
        const bgColor = type === 'success' ? 'bg-green-500' : 'bg-red-500';
        const icon = type === 'success' ? 'fa-check-circle' : 'fa-times-circle';

        const notification = document.createElement('div');
        notification.className = `fixed bottom-5 right-5 ${bgColor} text-white px-5 py-3 rounded-lg shadow-xl transform transition-all duration-300 translate-x-full z-50`;
        notification.innerHTML = `<i class="fas ${icon} mr-2"></i> ${message}`;

        document.body.appendChild(notification);

        // Animation d'entrée
        setTimeout(() => {
            notification.classList.remove('translate-x-full');
        }, 10);

        // Animation de sortie
        setTimeout(() => {
            notification.classList.add('translate-x-full');
            setTimeout(() => notification.remove(), 300);
        }, 3000);
    }

    /**
     * Récupère les événements depuis le serveur
     */
    async function fetchEvents() {
        try {
            const response = await fetch('/events', {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            console.log('Response status:', response.status);
            if (!response.ok) {
                const errorText = await response.text();
                console.error('Error response:', errorText);
                throw new Error('Network response was not ok: ' + response.status);
            }
            state.allEvents = await response.json();
            console.log('Events reçus:', state.allEvents);
            filterEvents();
        } catch (error) {
            console.error('Failed to fetch events:', error);
            showNotification("Erreur lors du chargement des événements.", 'error');
        }
    }

    /**
     * Filtre les événements selon le cours sélectionné
     */
    function filterEvents() {
        if (state.selectedCourse === 'all') {
            state.events = state.allEvents;
        } else {
            state.events = state.allEvents.filter(e => 
                e.course_id == state.selectedCourse || e.type === 'event'
            );
        }
        console.log('Events filtrés:', state.events);
        renderCalendar();
    }

    /**
     * Génère et affiche le calendrier pour le mois en cours
     */
    function renderCalendar() {
        const year = state.date.getFullYear();
        const month = state.date.getMonth();

        const firstDayOfMonth = new Date(year, month, 1).getDay(); // 0=Sun, 1=Mon...
        const adjustedFirstDay = (firstDayOfMonth === 0) ? 6 : firstDayOfMonth - 1; // 0=Mon...
        const daysInMonth = new Date(year, month + 1, 0).getDate();

        currentMonthEl.textContent = state.date.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });
        calendarEl.innerHTML = '';

        // Jours vides au début
        for (let i = 0; i < adjustedFirstDay; i++) {
            calendarEl.innerHTML += `<div class="border-t border-l border-gray-200 dark:border-gray-700"></div>`;
        }

        // Jours du mois
        const today = new Date();
        for (let day = 1; day <= daysInMonth; day++) {
            const isToday = day === today.getDate() && month === today.getMonth() && year === today.getFullYear();
            const dayEvents = state.events.filter(e => {
                const eventDate = new Date(e.date ?? (e.timestart * 1000));
                return eventDate.getDate() === day && eventDate.getMonth() === month && eventDate.getFullYear() === year;
            });

            let dayHtml = `
                <div class="border-t border-l border-gray-200 dark:border-gray-700 p-2 h-full flex flex-col ${isToday ? 'bg-indigo-50 dark:bg-indigo-900/20' : ''}">
                    <div class="font-semibold ${isToday ? 'text-indigo-600 dark:text-indigo-400' : 'text-gray-700 dark:text-gray-300'}">${day}</div>
                    <ul class="mt-1 space-y-1 overflow-y-auto text-xs flex-grow">
                        ${dayEvents.map(e => `<li class="bg-indigo-100 dark:bg-indigo-900/50 text-indigo-800 dark:text-indigo-200 p-1 rounded truncate">${e.title ?? e.name}</li>`).join('')}
                    </ul>
                </div>
            `;
            calendarEl.innerHTML += dayHtml;
        }
    }

    /**
     * Gère l'affichage du modal
     */
    function toggleModal(show) {
        if (show) {
            eventModal.classList.remove('hidden');
            setTimeout(() => modalContent.classList.remove('opacity-0', '-translate-y-4'), 10);
        } else {
            modalContent.classList.add('opacity-0', '-translate-y-4');
            setTimeout(() => {
                eventModal.classList.add('hidden');
                eventForm.reset();
                toggleEventTypeFields();
            }, 200);
        }
    }

    /**
     * Gère l'affichage des champs conditionnels dans le formulaire du modal
     */
    function toggleEventTypeFields() {
        const type = typeSelect.value;
        document.getElementById("courseField").style.display = (type === "cours") ? "block" : "none";
        document.getElementById("categoryField").style.display = (type === "categorie") ? "block" : "none";
    }

    // ===================================
    // == Écouteurs d'événements        ==
    // ===================================
    prevMonthBtn.addEventListener('click', () => {
        state.date.setMonth(state.date.getMonth() - 1);
        renderCalendar();
    });

    nextMonthBtn.addEventListener('click', () => {
        state.date.setMonth(state.date.getMonth() + 1);
        renderCalendar();
    });

    openModalBtn.addEventListener('click', () => {
        console.log('Modal button clicked');
        toggleModal(true);
    });
    closeModalBtn.addEventListener('click', () => toggleModal(false));
    eventModal.addEventListener('click', e => e.target === eventModal && toggleModal(false));
    typeSelect.addEventListener('change', toggleEventTypeFields);

    // Écouteur pour le filtre de cours
    courseCategorySelect.addEventListener('change', function() {
        state.selectedCourse = this.value;
        console.log('Filtre cours changé:', state.selectedCourse);
        filterEvents();
    });

    eventForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        try {
            const response = await fetch('/events', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin', // Inclure les cookies de session
                headers: { 
                    'X-CSRF-TOKEN': formData.get('_token'),
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            console.log('Create response status:', response.status); // Debug
            if (!response.ok) {
                 const errorText = await response.text();
                 console.error('Server error response:', errorText); // Debug détaillé
                 throw new Error('Server responded with ' + response.status + ': ' + errorText);
            }
            const result = await response.json();
            console.log('Event created:', result); // Debug log
            showNotification('Événement créé avec succès !');
            toggleModal(false);
            fetchEvents(); // Recharger les événements
        } catch (error) {
            console.error('Failed to submit event:', error);
            showNotification("Erreur lors de la création de l'événement.", 'error');
        }
    });

    // ===================================
    // == Initialisation                ==
    // ===================================
    fetchEvents();
    @if(session('success'))
        showNotification("{{ session('success') }}");
    @endif
});
</script>
@endpush