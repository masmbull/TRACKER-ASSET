@extends('layouts.app')

@section('title', 'Users')

@section('content')
<x-page-header title="Users" subtitle="Manage user accounts and access.">
    <x-slot:actions>
        @can('import', App\Models\User::class)
            <x-button variant="secondary" size="sm" :href="route('users.import')"><x-icon name="download" class="h-4 w-4" /> Import Excel</x-button>
        @endcan
        @can('create', App\Models\User::class)
            <x-button variant="primary" size="sm" :href="route('users.create')">+ Add User</x-button>
        @endcan
    </x-slot:actions>
</x-page-header>

@if(session('import_result'))
    @php $imported = session('import_result'); @endphp
    <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-theme-sm text-success-700 dark:border-success-500/20 dark:bg-success-500/10 dark:text-success-300">
        Imported: <strong>{{ $imported['created'] }}</strong> created, <strong>{{ $imported['updated'] }}</strong> updated, <strong>{{ $imported['assignments'] }}</strong> assigned to assets, <strong>{{ $imported['skipped'] }}</strong> skipped.
    </div>
@endif

<form method="GET" action="{{ route('users.index') }}" class="mb-5 flex flex-wrap items-end gap-2">
    <div class="flex-1 min-w-[200px]">
        <label class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">Search</label>
        <x-input type="text" name="search" :value="request('search')" placeholder="Name, email, department…" />
    </div>
    <x-button type="submit" variant="primary" size="sm">Search</x-button>
    @if(request('search'))
        <a href="{{ route('users.index') }}" class="inline-flex items-center rounded-[4px] px-3 py-1.5 text-[12px] font-semibold text-[#5A5F6B] transition hover:text-[#17181C] dark:text-gray-400">Clear</a>
    @endif
</form>

@if(config('services.entra.directory') && config('services.entra.enabled'))
<div id="m365-directory" class="mb-4">
    <label for="m365-q" class="block text-sm font-medium mb-1">Find in Microsoft 365</label>
    <x-input id="m365-q" type="text" autocomplete="off" placeholder="Search name, email, department, job title, company..." />
    <p id="m365-status" class="text-sm text-gray-600 dark:text-gray-300 mt-2"></p>
    <ul id="m365-results" class="mt-2 divide-y border rounded max-w-xl"></ul>
</div>

<script>
(function () {
    const input = document.getElementById('m365-q');
    const status = document.getElementById('m365-status');
    const list = document.getElementById('m365-results');
    const url = @json(route('users.directory'));
    let timer = null;
    let controller = null;

    function render(results) {
        list.innerHTML = '';
        results.forEach(function (person) {
            const row = document.createElement('li');
            row.className = 'py-2 text-sm';
            row.textContent = person.name + ' — ' + person.email;
            const detail = document.createElement('div');
            detail.className = 'text-xs text-gray-500 dark:text-gray-400';
            detail.textContent = [person.job_title, person.department, person.company]
                .filter(Boolean).join(' · ');
            row.appendChild(detail);
            list.appendChild(row);
        });
    }

    input.addEventListener('input', function () {
        const q = input.value.trim();

        clearTimeout(timer);
        controller?.abort();

        if (q.length < 2) {
            status.textContent = '';
            list.innerHTML = '';
            return;
        }

        timer = setTimeout(function () {
            controller = new AbortController();
            fetch(url + '?q=' + encodeURIComponent(q), { signal: controller.signal, headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json().then(function (body) { return { ok: r.ok, body: body }; }); })
                .then(function (r) {
                    if (!r.ok && r.body.error) {
                        status.textContent = r.body.error;
                        list.innerHTML = '';
                        return;
                    }
                    status.textContent = r.body.results.length
                        ? r.body.results.length + ' found'
                        : 'No match in Microsoft 365.';
                    render(r.body.results);
                })
                .catch(function (e) { if (e.name !== 'AbortError') { status.textContent = 'Search failed. Try again.'; } });
        }, 300);
    });
})();
</script>
@endif

@if($users->count() > 0)
<x-table :headers="['Name', 'Email', 'Role', 'Department', 'Status', 'Actions']">
    @foreach($users as $user)
    <tr class="border-b border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-gray-800">
        <td class="py-3 px-4">{{ $user->name }}</td>
        <td class="py-3 px-4">{{ $user->email }}</td>
        <td class="py-3 px-4"><x-badge variant="gray">{{ $user->role }}</x-badge></td>
        <td class="py-3 px-4">{{ $user->department }}</td>
        <td class="py-3 px-4">
            @if($user->is_active)
                <x-badge variant="success">Active</x-badge>
            @else
                <x-badge variant="error">Inactive</x-badge>
            @endif
        </td>
        <td class="py-3 px-4"><a href="{{ route('users.edit', $user) }}" class="text-brand-600 hover:text-brand-700 dark:text-brand-400">Edit</a></td>
    </tr>
    @endforeach
</x-table>

{{ $users->links('components.pagination') }}
@else
<x-card class="text-center py-12">
    <p class="text-theme-sm text-gray-400">No users found.</p>
</x-card>
@endif
@endsection