<div x-data="{ 
    theme: localStorage.getItem('theme') || 'auto',
    setTheme(val) {
        this.theme = val;
        if (val === 'auto') {
            localStorage.removeItem('theme');
        } else {
            localStorage.setItem('theme', val);
        }
        
        // Appliquer immédiatement le changement
        const isDark = val === 'dark' || (val === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        if (isDark) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    }
}" class="relative">
    <x-dropdown align="right" width="w-32" contentClasses="py-1 bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700">
        <x-slot name="trigger">
            <button class="flex items-center justify-center w-10 h-10 rounded-full text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700/50 focus:outline-none transition-colors duration-200"
                title="Changer le thème">
                <i class="fas fa-sun text-lg transition-transform duration-200" x-show="theme === 'light'" x-cloak></i>
                <i class="fas fa-moon text-lg transition-transform duration-200" x-show="theme === 'dark'" x-cloak></i>
                <i class="fas fa-desktop text-lg transition-transform duration-200" x-show="theme === 'auto'" x-cloak></i>
            </button>
        </x-slot>

        <x-slot name="content">
            <div class="px-1 py-1 space-y-1">
                <button @click="setTheme('light')" 
                    class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-md flex items-center gap-3 transition-colors"
                    :class="{ 'bg-gray-100 dark:bg-gray-700 font-semibold text-indigo-600 dark:text-indigo-400': theme === 'light' }">
                    <i class="fas fa-sun w-4"></i>
                    <span>Clair</span>
                </button>

                <button @click="setTheme('dark')" 
                    class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-md flex items-center gap-3 transition-colors"
                    :class="{ 'bg-gray-100 dark:bg-gray-700 font-semibold text-indigo-600 dark:text-indigo-400': theme === 'dark' }">
                    <i class="fas fa-moon w-4"></i>
                    <span>Sombre</span>
                </button>

                <button @click="setTheme('auto')" 
                    class="w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-md flex items-center gap-3 transition-colors"
                    :class="{ 'bg-gray-100 dark:bg-gray-700 font-semibold text-indigo-600 dark:text-indigo-400': theme === 'auto' }">
                    <i class="fas fa-desktop w-4"></i>
                    <span>Système</span>
                </button>
            </div>
        </x-slot>
    </x-dropdown>
</div>
