@props(['story', 'usages', 'label' => 'Used in'])

@if ($usages->isNotEmpty())
    <div class="border-t border-gray-200 dark:border-gray-700 pt-6">
        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">
            {{ $label }} {{ $usages->count() }} {{ Str::plural('paragraph', $usages->count()) }}
        </h3>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        <th class="py-2 pr-4 font-medium">Chapter</th>
                        <th class="py-2 pr-4 font-medium">Section</th>
                        <th class="py-2 pr-4 font-medium">Paragraph</th>
                        <th class="py-2 pr-4 font-medium">Excerpt</th>
                        <th class="py-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach ($usages as $usage)
                        <tr class="text-gray-700 dark:text-gray-300 align-top">
                            <td class="py-2 pr-4">{{ $usage['chapter_title'] }}</td>
                            <td class="py-2 pr-4">{{ $usage['section_title'] }}</td>
                            <td class="py-2 pr-4 whitespace-nowrap">
                                <a href="{{ route('stories.show', $story) }}#paragraph-{{ $usage['paragraph_id'] }}" class="text-blue-600 dark:text-blue-400 hover:underline">
                                    ¶ {{ $usage['paragraph_number'] }}
                                </a>
                            </td>
                            <td class="py-2 pr-4 text-gray-500 dark:text-gray-400">{{ $usage['excerpt'] }}</td>
                            <td class="py-2 whitespace-nowrap">
                                <a href="{{ route('paragraphs.edit', $usage['paragraph_id']) }}" class="text-xs text-blue-600 dark:text-blue-400 hover:underline">Edit</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
