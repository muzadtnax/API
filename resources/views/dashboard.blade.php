<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="space-y-6">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-900">
                        {{ __("You're logged in!") }}
                    </div>
                </div>

                @if (Auth::user()->role === 'admin')
                <section class="overflow-hidden rounded-lg bg-white shadow-sm">
                    <div class="flex flex-col gap-4 border-b border-gray-200 p-6 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">Data Database</h3>
                            <p class="mt-1 text-sm text-gray-600">Data tabel ditampilkan langsung dari API.</p>
                        </div>
                        <label class="block text-sm font-medium text-gray-700">
                            Pilih tabel
                            <select id="database-table" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:w-64">
                                <option value="users">Memuat tabel...</option>
                            </select>
                        </label>
                    </div>

                    <div id="database-status" class="px-6 py-4 text-sm text-gray-600" role="status" aria-live="polite">
                        Mengambil data dari database...
                    </div>
                    <div id="database-results" class="hidden overflow-x-auto"></div>
                    <div class="flex items-center justify-between border-t border-gray-200 px-6 py-4">
                        <a id="database-api-link" href="{{ url('/admin/database/data?table=users') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                            Buka respons JSON API
                        </a>
                        <div class="flex items-center gap-3">
                            <button id="database-previous" type="button" class="rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50" disabled>
                                Sebelumnya
                            </button>
                            <span id="database-pagination" class="text-sm text-gray-600"></span>
                            <button id="database-next" type="button" class="rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50" disabled>
                                Berikutnya
                            </button>
                        </div>
                    </div>
                </section>
                @endif
            </div>
        </div>
    </div>

    <script>
        (() => {
            const endpoint = @json(route('admin.database.data'));
            const tableSelect = document.getElementById('database-table');
            const status = document.getElementById('database-status');
            const results = document.getElementById('database-results');
            const previousButton = document.getElementById('database-previous');
            const nextButton = document.getElementById('database-next');
            const pagination = document.getElementById('database-pagination');
            const apiLink = document.getElementById('database-api-link');
            let currentTable = 'users';
            let currentPage = 1;

            function updateApiLink(tableName, page) {
                const url = new URL(endpoint, window.location.origin);
                url.searchParams.set('table', tableName);
                url.searchParams.set('page', String(page));
                apiLink.href = url.toString();
            }

            function showStatus(message, isError = false) {
                status.textContent = message;
                status.classList.toggle('text-red-600', isError);
                status.classList.toggle('text-gray-600', !isError);
                status.classList.remove('hidden');
                results.classList.add('hidden');
            }

            function renderTable(columns, rows) {
                results.replaceChildren();

                if (!rows.length) {
                    showStatus('Tabel ini belum memiliki data.');
                    return;
                }

                const table = document.createElement('table');
                table.className = 'min-w-full divide-y divide-gray-200';
                const head = document.createElement('thead');
                head.className = 'bg-gray-50';
                const headerRow = document.createElement('tr');

                columns.forEach((column) => {
                    const cell = document.createElement('th');
                    cell.scope = 'col';
                    cell.className = 'whitespace-nowrap px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500';
                    cell.textContent = column;
                    headerRow.appendChild(cell);
                });

                head.appendChild(headerRow);
                table.appendChild(head);

                const body = document.createElement('tbody');
                body.className = 'divide-y divide-gray-200 bg-white';
                rows.forEach((row) => {
                    const rowElement = document.createElement('tr');
                    columns.forEach((column) => {
                        const cell = document.createElement('td');
                        cell.className = 'max-w-sm whitespace-pre-wrap break-words px-6 py-4 text-sm text-gray-700';
                        const value = row[column];
                        cell.textContent = value === null || value === undefined
                            ? '—'
                            : (typeof value === 'object' ? JSON.stringify(value) : String(value));
                        rowElement.appendChild(cell);
                    });
                    body.appendChild(rowElement);
                });

                table.appendChild(body);
                results.appendChild(table);
                status.classList.add('hidden');
                results.classList.remove('hidden');
            }

            async function loadData(tableName, page = 1) {
                currentTable = tableName;
                currentPage = page;
                updateApiLink(tableName, page);
                showStatus('Mengambil data dari database...');
                previousButton.disabled = true;
                nextButton.disabled = true;
                pagination.textContent = '';

                try {
                    const url = new URL(endpoint, window.location.origin);
                    url.searchParams.set('table', tableName);
                    url.searchParams.set('page', String(page));

                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    });
                    const payload = await response.json();

                    if (!response.ok || !payload.success) {
                        throw new Error(payload.message || 'Data database gagal dimuat.');
                    }

                    const data = payload.data;
                    tableSelect.replaceChildren();
                    data.tables.forEach((name) => {
                        const option = document.createElement('option');
                        option.value = name;
                        option.textContent = name;
                        tableSelect.appendChild(option);
                    });
                    tableSelect.value = data.table || '';

                    if (!data.table) {
                        showStatus('Tidak ada tabel aplikasi yang dapat ditampilkan.');
                        return;
                    }

                    renderTable(data.columns, data.rows);
                    const pageInfo = data.pagination;
                    if (pageInfo) {
                        pagination.textContent = `Halaman ${pageInfo.current_page} dari ${pageInfo.last_page} · ${pageInfo.total} baris`;
                        previousButton.disabled = pageInfo.current_page <= 1;
                        nextButton.disabled = pageInfo.current_page >= pageInfo.last_page;
                    }
                } catch (error) {
                    showStatus(error.message || 'Terjadi kesalahan saat mengambil data.', true);
                }
            }

            tableSelect.addEventListener('change', () => loadData(tableSelect.value));
            previousButton.addEventListener('click', () => loadData(currentTable, currentPage - 1));
            nextButton.addEventListener('click', () => loadData(currentTable, currentPage + 1));
            loadData(currentTable);
        })();
    </script>
</x-app-layout>
