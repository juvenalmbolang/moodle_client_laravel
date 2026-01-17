<div class="rounded-lg overflow-hidden border border-gray-200 dark:border-gray-700 shadow-md bg-white dark:bg-gray-800 transition-colors duration-200">
    <a class="cursor-pointer block h-full" href="{{ route('courses.show', $course) }}">
        <div class="h-24 overflow-hidden bg-gray-200 dark:bg-gray-700">
            <img src="{{ $course->img ?? 'images/mathematics.jpeg' }}" alt="{{ $course->fullname ?? 'No name' }} image" class="w-full h-full object-cover" />
        </div>
        <div class="h-24 p-3 flex flex-col justify-between">
            <div class="font-bold text-lg leading-tight text-gray-800 dark:text-gray-100 line-clamp-2">
                {{ $course->fullname ?? 'No name' }}
            </div>
            <div class="italic text-sm text-gray-600 dark:text-gray-400 truncate">
                {{ $course->category->name ?? 'No category' }}
            </div>
        </div>
    </a>
</div>
