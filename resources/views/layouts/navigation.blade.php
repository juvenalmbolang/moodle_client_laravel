<nav x-data="navigationData()" class="bg-white/90 backdrop-blur-sm dark:bg-gray-800/90 shadow-md sticky top-0 z-50 border-b border-gray-200/80 dark:border-gray-700/80">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-20">

            <!-- Logo & Main Navigation -->
            <div class="flex items-center gap-10">
                <!-- Logo -->
                <div class="shrink-0">
                    <a href="{{ route('home') }}" class="flex items-center gap-3">
                        <x-application-logo class="block h-10 w-auto text-indigo-600 dark:text-indigo-400" />
                        <span class="font-bold text-xl text-gray-800 dark:text-gray-200 hidden lg:block">LearnPlatform</span>
                    </a>
                </div>

                <!-- Navigation Links -->
                <nav class="hidden space-x-2 md:flex">
                    <x-nav-link :href="route('home')" :active="request()->routeIs('home')">
                        {{ __('Accueil') }}
                    </x-nav-link>
                    <x-nav-link :href="route('courses.index')" :active="request()->routeIs('courses.index')">
                        {{ __('Cours') }}
                    </x-nav-link>
                    <x-nav-link :href="route('assignments.index')" :active="request()->routeIs('assignments.index')">
                        {{ __('Évaluations') }}
                    </x-nav-link>
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        {{ __('Tableau de bord') }}
                    </x-nav-link>

                    @role('ROLE_ADMIN')
                    <x-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')">
                        {{ __('Admin') }}
                    </x-nav-link>
                    @endrole
                </nav>
            </div>

            <!-- Right side Actions & User Menu -->
            <div class="hidden sm:flex items-center gap-4">

                <!-- Sync Button -->
                <form id="syncForm" action="{{ route('synchronisation') }}" method="POST" class="flex items-center" @submit.prevent="handleSync">
                    @csrf
                    <button
                        type="submit"
                        :disabled="isSyncing"
                        class="relative p-2 rounded-full text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700 hover:text-indigo-600 dark:hover:text-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-all duration-300"
                        aria-label="Actualiser les données"
                        title="synchroniser les données avec moodle">
                        <i class="fas fa-sync-alt h-5 w-5" :class="{'animate-spin': isSyncing}"></i>
                    </button>
                </form>

                <!-- Icon Links -->
                <a href="/about" class="p-2 rounded-full text-gray-500 hover:bg-gray-100 hover:text-indigo-600 transition-colors duration-300" aria-label="À propos de nous">
                    <i class="fas fa-info-circle h-5 w-5"></i>
                </a>
                <a href="/contact" class="p-2 rounded-full text-gray-500 hover:bg-gray-100 hover:text-indigo-600 transition-colors duration-300" aria-label="Nous contacter">
                    <i class="fas fa-envelope h-5 w-5"></i>
                </a>

                <div class="w-px h-6 bg-gray-200 mx-2"></div>

                <!-- Settings Dropdown -->
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="flex items-center gap-3 text-sm font-medium text-gray-600 dark:text-gray-300 hover:text-indigo-600 dark:hover:text-indigo-400 focus:outline-none transition-all duration-300">
                            <span class="hidden md:inline">{{ Auth::user()->name ?? 'Invité' }}</span>
                            <div class="h-10 w-10 rounded-full bg-indigo-100 dark:bg-indigo-900/50 flex items-center justify-center overflow-hidden">
                                @if(Auth::user() && Auth::user()->avatar)
                                <img src="{{ Auth::user()->avatar }}" alt="Avatar" class="h-full w-full object-cover">
                                @else
                                <span class="font-bold text-indigo-600 dark:text-indigo-400">{{ Auth::user() ? strtoupper(substr(Auth::user()->name, 0, 2)) : 'G' }}</span>
                                @endif
                            </div>
                            <svg class="h-5 w-5 text-gray-400 dark:text-gray-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        @auth
                        <div class="px-4 py-2 border-b border-gray-100 dark:border-gray-700">
                            <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ Auth::user()->name }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ Auth::user()->email }}</p>
                        </div>
                        <x-dropdown-link :href="route('profile.edit')" class="flex items-center gap-3">
                            <i class="fa-solid fa-user-circle w-5 h-5 text-gray-400"></i>
                            {{ __('Mon Profil') }}
                        </x-dropdown-link>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();" class="flex items-center gap-3 text-red-600 hover:!bg-red-50">
                                <i class="fa-solid fa-sign-out-alt w-5 h-5 text-red-400"></i>
                                {{ __('Déconnexion') }}
                            </x-dropdown-link>
                        </form>
                        @else
                        <x-dropdown-link :href="route('login')" class="flex items-center gap-3">
                            <i class="fa-solid fa-sign-in-alt w-5 h-5 text-gray-400"></i>
                            {{ __('Se connecter') }}
                        </x-dropdown-link>
                        <x-dropdown-link :href="route('register')" class="flex items-center gap-3">
                            <i class="fa-solid fa-user-plus w-5 h-5 text-gray-400"></i>
                            {{ __('S\'inscrire') }}
                        </x-dropdown-link>
                        @endauth
                    </x-slot>
                </x-dropdown>

                <!-- Dark Mode Dropdown -->
                <x-dark-mode-toggle />
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-900 focus:outline-none focus:bg-gray-100 dark:focus:bg-gray-900 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden border-t border-gray-200 dark:border-gray-700" x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="transform opacity-0 scale-95"
        x-transition:enter-end="transform opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="transform opacity-100 scale-100"
        x-transition:leave-end="transform opacity-0 scale-95">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('home')" :active="request()->routeIs('home')">{{ __('Accueil') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('courses.index')" :active="request()->routeIs('courses.index')">{{ __('Cours') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('assignments.index')" :active="request()->routeIs('assignments.index')">{{ __('Évaluations') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">{{ __('Tableau de bord') }}</x-responsive-nav-link>
            @role('ROLE_ADMIN')
            <x-responsive-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')">{{ __('Admin') }}</x-responsive-nav-link>
            @endrole
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200 dark:border-gray-700">
            @auth
            <div class="flex items-center px-4 mb-3">
                <div class="shrink-0 h-10 w-10 rounded-full bg-indigo-100 dark:bg-indigo-900/50 flex items-center justify-center overflow-hidden">
                    @if(Auth::user()->avatar)
                    <img src="{{ Auth::user()->avatar }}" alt="Avatar" class="h-full w-full object-cover">
                    @else
                    <span class="font-bold text-indigo-600 dark:text-indigo-400">{{ strtoupper(substr(Auth::user()->name, 0, 2)) }}</span>
                    @endif
                </div>
                <div class="ms-3">
                    <div class="font-bold text-base text-gray-800 dark:text-gray-200">{{ Auth::user()->name }}</div>
                    <div class="font-medium text-sm text-gray-500 dark:text-gray-400">{{ Auth::user()->email }}</div>
                </div>
            </div>
            <div class="space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">{{ __('Mon Profil') }}</x-responsive-nav-link>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-responsive-nav-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                        {{ __('Déconnexion') }}
                    </x-responsive-nav-link>
                </form>
            </div>
            @else
            <div class="space-y-1">
                <x-responsive-nav-link :href="route('login')">{{ __('Se connecter') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('register')">{{ __('S\'inscrire') }}</x-responsive-nav-link>
            </div>
            @endauth
        </div>
    </div>

    <!-- Offline Indicator -->
    <div x-show="!isOnline" 
         x-cloak
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-2"
         class="absolute top-full left-0 w-full bg-red-500 text-white text-center py-2 text-sm font-medium shadow-md z-40 flex justify-center items-center gap-2">
        <i class="fas fa-wifi-slash"></i>
        <span>Vous êtes hors ligne. Vérifiez votre connexion internet.</span>
    </div>

    <!-- Online Restored Toast -->
    <div x-show="showOnlineMessage" 
         x-cloak
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-300"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 translate-y-4"
         class="fixed bottom-6 left-1/2 transform -translate-x-1/2 bg-green-600 text-white px-6 py-3 rounded-full shadow-lg z-50 flex items-center gap-3">
        <i class="fas fa-wifi"></i>
        <span class="font-medium">Connexion rétablie !</span>
    </div>
    
    <!-- Progress Bar -->
    <div x-show="isSyncing" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 transform scale-y-0"
         x-transition:enter-end="opacity-100 transform scale-y-100"
         x-transition:leave="transition ease-in duration-300"
         x-transition:leave-start="opacity-100 transform scale-y-100"
         x-transition:leave-end="opacity-0 transform scale-y-0"
         class="absolute bottom-0 left-0 w-full h-1.5 bg-gray-100">
        <div class="h-full bg-indigo-600 shadow-[0_0_10px_rgba(79,70,229,0.5)] transition-all duration-500 ease-out" 
             :style="'width: ' + progress + '%'">
        </div>
    </div>
    
    <!-- Progress Message Tooltip -->
    <div x-show="isSyncing" 
         x-transition
         class="absolute bottom-[-2.5rem] right-4 bg-white/90 backdrop-blur border border-gray-200 text-gray-700 text-xs font-medium px-3 py-1.5 rounded-lg shadow-lg z-40 flex items-center gap-2">
        <i class="fas fa-circle-notch fa-spin text-indigo-600"></i>
        <span x-text="progressMessage"></span>
        <span class="font-bold text-indigo-600" x-text="progress + '%'"></span>
    </div>
</nav>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('navigationData', () => ({
            open: false,
            isSyncing: false,
            progress: 0,
            progressMessage: '',
            isOnline: navigator.onLine,
            showOnlineMessage: false,

            init() {
                // État initial
                this.isOnline = navigator.onLine;

                // Fonction pour gérer le retour en ligne
                const handleOnline = () => {
                    console.log('Connexion rétablie (event)');
                    if (!this.isOnline) {
                        this.isOnline = true;
                        this.showOnlineMessage = true;
                        setTimeout(() => this.showOnlineMessage = false, 4000);
                    }
                };

                // Fonction pour gérer la perte de connexion
                const handleOffline = () => {
                    console.log('Connexion perdue (event)');
                    this.isOnline = false;
                };

                // Écouteurs d'événements API Navigateur
                window.addEventListener('online', handleOnline);
                window.addEventListener('offline', handleOffline);

                // Polling de sécurité
                setInterval(async () => {
                    if (!navigator.onLine) {
                        if (this.isOnline) handleOffline();
                        return;
                    }

                    try {
                        await fetch('https://www.google.com/favicon.ico', { mode: 'no-cors', cache: 'no-store' });
                        if (!this.isOnline) handleOnline();
                    } catch (error) {
                        console.log('Échec du ping internet', error);
                        if (this.isOnline) handleOffline();
                    }
                }, 5000);
            },

            async handleSync() {
                if (this.isSyncing) return;
                this.isSyncing = true;
                this.progress = 0;
                this.progressMessage = 'Démarrage...';

                try {
                    const form = document.getElementById('syncForm');
                    const formData = new FormData(form);
                    const response = await fetch(form.action, {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-CSRF-TOKEN': formData.get('_token'),
                            'Accept': 'application/json'
                        }
                    });
                    if (response.ok) {
                        const data = await response.json();
                        if (data.job_id) {
                            this.pollProgress(data.job_id);
                        } else {
                            console.log('Synchronisation réussie (directe)');
                            this.progress = 100;
                            setTimeout(() => location.reload(), 1000);
                        }
                    } else {
                        alert('Erreur lors du lancement de la synchronisation');
                        this.isSyncing = false;
                    }
                } catch (error) {
                    console.error('Erreur:', error);
                    alert('Erreur technique lors de la synchronisation');
                    this.isSyncing = false;
                }
            },

            async pollProgress(jobId) {
                const interval = setInterval(async () => {
                    try {
                        const res = await fetch(`/synchronisation/progress/${jobId}`);
                        const data = await res.json();
                        
                        if (data.status === 'not_found' && this.progress === 0) return;

                        this.progress = data.progress;
                        this.progressMessage = data.message;
                        
                        if (data.status === 'completed' || data.progress >= 100) {
                            clearInterval(interval);
                            this.progress = 100;
                            setTimeout(() => location.reload(), 1000);
                        } else if (data.status === 'failed') {
                            clearInterval(interval);
                            this.isSyncing = false;
                            alert('Erreur: ' + data.message);
                        }
                    } catch (e) {
                        console.error(e);
                    }
                }, 1000);
            }
        }));
    });
</script>