<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ $location->name }}</h2>
            <div class="flex gap-2">
                <a href="{{ route('locations.edit', $location) }}" class="inline-flex items-center px-4 py-2 bg-green-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-700 transition">Edit</a>
                <a href="{{ route('stories.locations.index', $location->story) }}" class="inline-flex items-center px-4 py-2 bg-white dark:bg-gray-800 border border-gray-300 rounded-md font-semibold text-xs text-gray-700 dark:text-gray-300 uppercase tracking-widest shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition">Back</a>
            </div>
        </div>
    </x-slot>
    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 bg-green-100 dark:bg-green-900 border border-green-400 text-green-700 dark:text-green-300 px-4 py-3 rounded">{{ session('success') }}</div>
            @endif
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg overflow-hidden">
                @if ($location->image)
                    <img src="{{ asset('storage/' . $location->image) }}" alt="{{ $location->name }}" class="w-full h-96 object-cover">
                @endif
                <div class="p-6">
                    @if ($location->description)
                        <div class="prose dark:prose-invert max-w-none mb-6">{{ $location->description }}</div>
                    @endif

                    <x-used-in :story="$location->story" :usages="$usages" label="Appears in" />
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
