<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-medium uppercase tracking-[0.2em] text-indigo-600">Panel Admin</p>
                <h1 class="mt-1 text-2xl font-semibold text-slate-900">Data Database</h1>
            </div>
            <p class="text-sm text-slate-500">Data aktual dari tabel database</p>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Data ditampilkan per 50 baris. Kolom kredensial dan tabel internal seperti token, sesi, cache, dan antrean tidak ditampilkan.
            </div>

            <div class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <form method="GET" action="{{ route('admin.database.index') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <label for="table" class="block flex-1">
                        <span class="mb-2 block text-sm font-medium text-slate-700">Pilih tabel</span>
                        <select id="table" name="table" class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            @foreach ($tables as $availableTable)
                                <option value="{{ $availableTable }}" @selected($table === $availableTable)>
                                    {{ $availableTable }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="inline-flex justify-center rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700">
                        Tampilkan data
                    </button>
                </form>
            </div>

            @if (! $table)
                <div class="rounded-2xl border border-slate-200 bg-white px-6 py-16 text-center shadow-sm">
                    <p class="font-medium text-slate-900">Tidak ada tabel aplikasi yang dapat ditampilkan</p>
                </div>
            @elseif (! $columns)
                <div class="rounded-2xl border border-slate-200 bg-white px-6 py-16 text-center shadow-sm">
                    <p class="font-medium text-slate-900">Tabel {{ $table }} tidak memiliki kolom yang aman untuk ditampilkan</p>
                </div>
            @else
                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-2 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div>
                            <h2 class="font-semibold text-slate-900">Tabel: {{ $table }}</h2>
                            <p class="mt-1 text-sm text-slate-500">{{ $rows->total() }} baris · {{ count($columns) }} kolom aman</p>
                        </div>
                        <span class="rounded-full bg-indigo-50 px-3 py-1 text-sm font-medium text-indigo-700">
                            Halaman {{ $rows->currentPage() }} dari {{ $rows->lastPage() }}
                        </span>
                    </div>

                    @if ($rows->isEmpty())
                        <div class="px-6 py-16 text-center">
                            <p class="font-medium text-slate-900">Tabel ini belum memiliki data</p>
                        </div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200">
                                <thead class="bg-slate-50">
                                    <tr>
                                        @foreach ($columns as $column)
                                            <th scope="col" class="whitespace-nowrap px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                                {{ $column }}
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    @foreach ($rows as $row)
                                        <tr class="transition hover:bg-slate-50">
                                            @foreach ($columns as $column)
                                                @php
                                                    $value = $row->{$column};
                                                    $displayValue = is_null($value)
                                                        ? '—'
                                                        : (is_scalar($value)
                                                            ? (string) $value
                                                            : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                                                @endphp
                                                <td class="max-w-sm px-6 py-4 text-sm text-slate-700">
                                                    <span class="block whitespace-pre-wrap break-words">{{ $displayValue }}</span>
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if ($rows->hasPages())
                        <div class="border-t border-slate-200 px-5 py-4 sm:px-6">
                            {{ $rows->links() }}
                        </div>
                    @endif
                </div>
            @endif

            <p class="mt-4 text-xs text-slate-500">
                API JSON: <code class="rounded bg-slate-100 px-1.5 py-0.5">GET /api/admin/database?table={{ $table ?? 'nama_tabel' }}</code>
            </p>
        </div>
    </div>
</x-app-layout>
