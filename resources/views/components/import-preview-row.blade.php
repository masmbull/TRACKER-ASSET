{{-- One preview row of the asset import. Shared by the first page and the
     "show all" section so their badges cannot drift apart. --}}
<tr class="border-b border-gray-100 align-top dark:border-gray-800">
    <td class="py-2 px-2 text-theme-sm text-gray-600 dark:text-gray-400">{{ $row['row'] }}</td>
    <td class="py-2 px-2">
        @php
            $badge = [
                'valid' => 'bg-success-100 text-success-700 dark:bg-success-500/10 dark:text-success-300',
                'warning' => 'bg-warning-100 text-warning-700 dark:bg-warning-500/10 dark:text-warning-300',
                'error' => 'bg-error-100 text-error-700 dark:bg-error-500/10 dark:text-error-300',
                'duplicate' => 'bg-gray-100 text-gray-700 dark:bg-gray-500/10 dark:text-gray-300',
            ][$row['status']] ?? 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300';
        @endphp
        <span class="rounded px-2 py-1 text-theme-xs font-medium {{ $badge }}">{{ $row['status'] }}</span>
    </td>
    <td class="py-2 px-2 text-theme-sm text-gray-600 dark:text-gray-400">{{ $row['data']['asset_id'] ?? '' }}</td>
    <td class="py-2 px-2 text-theme-sm text-gray-600 dark:text-gray-400">{{ $row['data']['serial_number'] ?? '' }}</td>
    <td class="py-2 px-2 text-theme-sm text-gray-600 dark:text-gray-400">{{ $row['data']['hostname'] ?? '' }}</td>
    <td class="py-2 px-2 text-theme-sm text-gray-600 dark:text-gray-400">{{ $row['data']['category_name'] ?? '' }}</td>
    <td class="py-2 px-2 text-theme-sm text-gray-600 dark:text-gray-400">{{ $row['data']['company_name'] ?? '' }}</td>
    <td class="py-2 px-2">
        @if($row['issues'])
            <ul class="ml-4 list-disc text-theme-xs text-gray-700 dark:text-gray-300">
                @foreach($row['issues'] as $issue)
                    <li>{{ $issue }}</li>
                @endforeach
            </ul>
        @else
            <span class="text-theme-xs text-success-600">OK</span>
        @endif
    </td>
</tr>
