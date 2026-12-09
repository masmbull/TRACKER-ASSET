@props(['headers' => [], 'emptyText' => 'No data found.', 'striped' => false, 'minWidth' => null])
<div {{ $attributes->class(['w-full overflow-x-auto']) }}>
    <table class="table-enterprise" @if($minWidth) style="min-width: {{ $minWidth }}" @endif>
        <thead>
            <tr>
                @foreach($headers as $header)
                <th>{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @if(isset($rows) && count($rows) > 0)
                {{ $rows }}
            @elseif($slot->isNotEmpty())
                {{ $slot }}
            @else
            <tr>
                <td colspan="{{ count($headers) }}"><span class="flex flex-col items-center gap-2 p-12"><x-icon name="inventory" class="h-7 w-7 opacity-60" /><span>{{ $emptyText }}</span></span></td>
            </tr>
            @endif
        </tbody>
    </table>
</div>
