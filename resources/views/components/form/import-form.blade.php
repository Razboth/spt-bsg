@php
    // Menu yang terdaftar di PasteImportConfig mendapat tab "Tempel dari Excel".
    // Menu lain tetap hanya memakai upload file seperti sebelumnya.
    $paste = \App\Support\Import\PasteImportConfig::find($menu_path ?? '');
    $pasteColumns = $paste['columns'] ?? [];
    $hasDecimal = collect($pasteColumns)->contains(fn ($c) => $c['type'] === 'decimal');
    $hasDate = collect($pasteColumns)->contains(fn ($c) => $c['type'] === 'date');
    $pasteInit = $paste ? [
        'url' => route(Str::replace('/', '.', $menu_path) . '.paste-import', [], false),
        'columns' => $pasteColumns,
    ] : null;
@endphp
<div class="card">
    <x-form.modal-header title="{{ $title }}" />
    <div class="separator mt-2 mb-5 d-flex"></div>

    @if($paste)
        <div class="card-body pt-0">
            <ul class="nav nav-tabs nav-line-tabs mb-5 fs-6">
                <li class="nav-item">
                    <a class="nav-link active" data-bs-toggle="tab" href="#import-tab-paste">Tempel dari Excel</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" data-bs-toggle="tab" href="#import-tab-file">Upload File</a>
                </li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="import-tab-paste" role="tabpanel">
                    <div id="paste-import-root">
                        <div data-paste="help" class="notice bg-light-primary rounded border-primary border border-dashed p-4 mb-5">
                            <div class="fs-7 text-gray-800">
                                <div class="fw-bold mb-1">Cara pakai</div>
                                <ol class="mb-3 ps-4">
                                    <li>Di Excel, blok area data <b>tanpa baris judul</b>, dari kolom
                                        <b>{{ $pasteColumns[0]['label'] }}</b> sampai
                                        <b>{{ $pasteColumns[count($pasteColumns) - 1]['label'] }}</b>
                                        ({{ count($pasteColumns) }} kolom, termasuk kolom NO).</li>
                                    <li>Salin (Ctrl+C), lalu tempel (Ctrl+V) pada kotak di bawah.</li>
                                    <li>Periksa tabel pratinjau. Baris yang bermasalah ditandai merah dan tidak dikirim.</li>
                                    <li>Tekan <b>Proses</b>. Data dikirim bertahap, jangan tutup halaman sampai selesai.</li>
                                </ol>
                                <div class="mb-1 fw-bold">Urutan kolom</div>
                                <div class="mb-2">
                                    @foreach($pasteColumns as $i => $col)
                                        <span class="badge {{ $col['unused'] ? 'badge-light' : 'badge-light-primary' }} me-1 mb-1"
                                              @if($col['unused']) title="Tidak dipakai importer, tapi harus tetap ada" @endif>
                                            {{ $i + 1 }}. {{ $col['label'] }}
                                        </span>
                                    @endforeach
                                </div>
                                @if($hasDate)
                                    <div class="text-gray-700">Tanggal dibaca sebagai <b>hari/bulan/tahun</b> (contoh 05/06/2025 = 5 Juni 2025).</div>
                                @endif
                                <a href="{{ $url }}" class="text-active-primary">Unduh template (.xlsx)</a>
                            </div>
                        </div>

                        @if($hasDecimal)
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <label class="fs-7 text-gray-700 mb-0">Format angka di Excel</label>
                                <select data-paste="locale" class="form-select form-select-sm w-auto">
                                    <option value="id">Indonesia (1.234,56)</option>
                                    <option value="en">Inggris (1,234.56)</option>
                                </select>
                            </div>
                        @endif

                        <textarea data-paste="input" class="form-control form-control-solid mb-3" rows="4"
                                  style="font-family: monospace; white-space: pre;" spellcheck="false"
                                  placeholder="Tempel data dari Excel di sini (Ctrl+V)"></textarea>

                        <div data-paste="summary" class="fs-7 mb-3"></div>

                        <div data-paste="preview-wrap" class="table-responsive border rounded d-none"
                             style="max-height: 340px; overflow: auto;">
                            <table class="table table-sm table-row-dashed align-middle mb-0 fs-8">
                                <thead data-paste="thead"></thead>
                                <tbody data-paste="tbody"></tbody>
                            </table>
                        </div>

                        <div data-paste="progress-wrap" class="d-none mt-4">
                            <div class="progress h-8px">
                                <div data-paste="progress-bar" class="progress-bar bg-primary" role="progressbar" style="width: 0%"></div>
                            </div>
                            <div data-paste="progress-text" class="fs-8 text-gray-600 mt-1"></div>
                        </div>

                        <div data-paste="notice" class="mt-4"></div>

                        <div class="d-flex justify-content-end gap-3 mt-5">
                            <button type="button" class="btn btn-light" data-paste="reset">Bersihkan</button>
                            <button type="button" class="btn btn-primary" data-paste="process" disabled>Proses</button>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="import-tab-file" role="tabpanel">
                    @include('components.form.import-file-form')
                </div>
            </div>
        </div>

        <script>
            (function () {
                var root = document.getElementById('paste-import-root');
                if (window.PasteImport && root) {
                    PasteImport.init(root, @json($pasteInit));
                }
            })();
        </script>
    @else
        @include('components.form.import-file-form')
    @endif
</div>
