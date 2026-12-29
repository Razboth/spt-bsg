@extends('layouts.app')
@section('content')
<div class="card">
    <form method="POST" id="form-edit" action="{{ route('settings.user-access.update', $role->id) }}">
        @csrf
        @method('PATCH')
        <x-form.header title="List Akses {{ $role->name }}" />
        <div class="separator mt-2 mb-5 d-flex"></div>
        @php
            $no = 0;
        @endphp
        <div class="card-body pt-0">
            <ul class="nav nav-tabs nav-line-tabs nav-line-tabs-2x mb-5 fs-6">
                @foreach($moduls as $key => $modul)
                    @if(in_array($modul->target, $rolePermissions))
                        @php $no++; @endphp
                        <li class="nav-item">
                            <a class="nav-link text-dark {{ $no == 1 ? 'active' : '' }}" data-bs-toggle="tab" href="#{{ $modul->target }}">{{ $modul->name }}</a>
                        </li>
                    @endif
                @endforeach
            </ul>

            @php
                $no = 0;
            @endphp
            <div class="tab-content" id="myTabContent">
                @foreach($moduls as $key => $modul)
                    @if(in_array($modul->target, $rolePermissions))
                        @php $no++; @endphp
                        <div class="tab-pane fade {{ $no == 1 ? 'show active' : '' }}" id="{{ $modul->target }}" role="tabpanel">
                            @foreach($modul->subModul as $subModul)
                                <div class="card-title mb-5">
                                    <h4 class="card-label">
                                        {{ $subModul->name }}
                                    </h4>
                                </div>
                                <table class="table table-rounded table-row-bordered border gy-5 gs-7 mb-5">
                                    <thead>
                                        <tr class="text-start text-gray-800 bg-gray-100 fw-bold fs-7 text-uppercase gs-0 border-bottom border-gray-200">
                                            <th width="10">No</th>
                                            <th width="*">Nama</th>
                                            @foreach($arrPermission as $key => $permission)
                                                <th width="120" class="text-center">{{ $permission }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody class="text-black fs-7">
                                    @foreach($subModul->appMenu as $k => $menu)
                                        <tr>
                                            <td>{{ $k + 1 }}</td>
                                            <td>{{ $menu->name }}</td>
                                            @foreach($arrPermission as $key => $permission)
                                                <td align="center">
                                                    @php
                                                        $permissionMenu = $key." ".$modul->target."/".$menu->target;
                                                    @endphp
                                                    @if(isset($permissionIds[$permissionMenu]))
                                                        <div class="form-check form-check-custom form-check-solid col-md-1">
                                                            <input class="form-check-input text-center align-middle" type="checkbox"
                                                                   {{ in_array($permissionMenu, $rolePermissions) ? 'checked' : '' }}
                                                                   value="{{ $key }}"
                                                                   data-perm-id="{{ $permissionIds[$permissionMenu] }}"
                                                                   name="access[{{ $modul->target }}][{{ $menu->target }}][{{ $key }}]" />
                                                        </div>
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            @endforeach
                        </div>
                        @endif
                @endforeach

            </div>
        </div>
    </form>
</div>
@endsection
@section('scripts')
<script>
    // Satu role bisa punya ratusan checkbox. Mengirim tiap checkbox sebagai
    // access[modul][menu][aksi]=aksi membuat body POST ~45 byte per centang dan
    // melewati batas WAF. Sebelum submit, ringkas jadi satu field berisi ID
    // permission (mis. "12-45-130"), lalu matikan checkbox agar tidak ikut terkirim.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('#btnSubmitForm');
        var form = document.getElementById('form-edit');
        if (!btn || !form || !form.contains(btn)) return;

        var ids = [];
        form.querySelectorAll('input[type="checkbox"][data-perm-id]').forEach(function (cb) {
            if (cb.checked) ids.push(cb.getAttribute('data-perm-id'));
            cb.disabled = true;
        });

        var hidden = form.querySelector('input[name="perm_ids"]');
        if (!hidden) {
            hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'perm_ids';
            form.appendChild(hidden);
        }
        hidden.value = ids.join('-');
    }, true);
</script>
@endsection
