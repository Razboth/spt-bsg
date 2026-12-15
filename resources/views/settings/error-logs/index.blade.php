@extends('layouts.app')
@section('content')
    <div class="card">
        <div class="card-header border-0 pt-6">
            <div class="card-toolbar">
                <form method="GET" id="form-filter" onsubmit="return false">
                    <div class="d-flex flex-wrap">
                        <x-views.search />
                        <x-views.filter-select name="filter_1" placeholder="File Log" :datas="$files" :value="$selectedFile" class="w-200px" />
                        <x-views.filter-select name="filter_2" placeholder="Semua Level" :datas="$levels" class="w-175px" />
                    </div>
                </form>
            </div>
        </div>
        <div class="card-body py-4">
            <div class="text-muted fs-7 mb-3">
                Menampilkan log terbaru (maksimal {{ \App\Services\Setting\LaravelLogService::MAX_BYTES / 1024 / 1024 }} MB terakhir dari file yang dipilih).
            </div>
            <div class="table-responsive">
                <table id="datatables" class="table table-rounded table-row-bordered border gy-5 gs-7">
                    <thead>
                    <tr class="text-start text-muted bg-gray-100 fw-bold fs-7 text-uppercase gs-0 border-bottom border-gray-200">
                        <th class="min-w-50px">No</th>
                        <th class="min-w-150px">Waktu</th>
                        <th class="min-w-100px">Level</th>
                        <th class="min-w-100px">Env</th>
                        <th class="min-w-300px w-100">Pesan</th>
                        <th class="min-w-50px">Detail</th>
                    </tr>
                    </thead>
                    <tbody class="text-black fs-7">
                    </tbody>
                </table>
                @php
                    $route = route(str_replace('/', '.', $menu_path).'.data');
                    $datas = array("datetime\t\tfalse", "level\t\tfalse", "env\t\tfalse", "message\ttext-break\tfalse", "detail\ttext-center\tfalse");
                @endphp
                <x-views.datatables :datas="$datas" :route="$route" def-order="0" def-order-status="desc"/>
            </div>
        </div>
    </div>
    <x-modal-form/>
@endsection
