<div class="card">
    <x-form.modal-header title="Detail Log Error"/>
    <div class="separator mt-2 mb-5 d-flex"></div>
    <div class="card-body pt-0">
        <div class="d-flex flex-wrap gap-5 mb-4 fs-7">
            <div><span class="text-muted">Waktu:</span> {{ $entry['datetime'] }}</div>
            <div><span class="text-muted">Level:</span> {{ strtoupper($entry['level']) }}</div>
            <div><span class="text-muted">Env:</span> {{ $entry['env'] }}</div>
            <div><span class="text-muted">File:</span> {{ $file }}</div>
        </div>
        <pre class="bg-gray-100 rounded p-4 fs-8 mh-500px overflow-auto" style="white-space: pre-wrap; word-break: break-word;">{{ $entry['body'] }}</pre>
    </div>
</div>
