<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ $reference->title }}</h2>
            <div class="flex gap-2">
                <a href="{{ route('references.edit', $reference) }}" class="inline-flex items-center px-4 py-2 bg-amber-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-amber-700 transition">Edit</a>
                <a href="{{ route('stories.references.index', $reference->story) }}" class="inline-flex items-center px-4 py-2 bg-white dark:bg-gray-800 border border-gray-300 rounded-md font-semibold text-xs text-gray-700 dark:text-gray-300 uppercase tracking-widest shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition">Back</a>
            </div>
        </div>
    </x-slot>
    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 bg-amber-100 dark:bg-amber-900 border border-amber-400 text-amber-700 dark:text-amber-300 px-4 py-3 rounded">{{ session('success') }}</div>
            @endif
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg overflow-hidden">
                @if ($reference->image)
                    <img src="{{ asset('storage/' . $reference->image) }}" alt="{{ $reference->title }}" class="w-full h-96 object-cover">
                @endif
                <div class="p-6">
                    @if ($reference->url)
                        <div class="mb-4">
                            <a href="{{ $reference->url }}" target="_blank" class="text-blue-600 dark:text-blue-400 hover:underline">{{ $reference->url }}</a>
                        </div>
                    @endif
                    @if ($reference->content)
                        <div class="prose dark:prose-invert max-w-none whitespace-pre-wrap mb-6">{{ $reference->content }}</div>
                    @endif

                    <x-used-in :story="$reference->story" :usages="$usages" label="Referenced in" />
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
