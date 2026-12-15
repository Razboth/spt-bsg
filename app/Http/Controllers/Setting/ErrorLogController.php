<?php

namespace App\Http\Controllers\Setting;

use App\Http\Controllers\Controller;
use App\Services\Setting\LaravelLogService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class ErrorLogController extends Controller
{
    private const LEVELS = [
        'emergency' => 'danger',
        'alert' => 'danger',
        'critical' => 'danger',
        'error' => 'danger',
        'warning' => 'warning',
        'notice' => 'info',
        'info' => 'primary',
        'debug' => 'secondary',
    ];

    public function __construct(private LaravelLogService $logService)
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $files = $this->logService->files();

        return view('settings.error-logs.index', [
            'files' => array_combine($files, $files),
            'selectedFile' => $files[0] ?? '',
            'levels' => collect(self::LEVELS)->keys()->mapWithKeys(fn ($level) => [$level => strtoupper($level)])->all(),
        ]);
    }

    /**
     * @throws Exception
     */
    public function data(Request $request)
    {
        if (!$request->ajax()) {
            return null;
        }

        $file = $request->get('filter_1') ?: ($this->logService->files()[0] ?? '');
        $level = $request->get('filter_2');
        $search = $request->get('search')['value'] ?? '';

        $entries = $this->logService->entries($file)
            ->when($level, fn ($entries) => $entries->where('level', $level))
            ->when($search !== '', fn ($entries) => $entries->filter(
                fn ($entry) => mb_stripos($entry['body'], $search) !== false
            ))
            ->map(fn ($entry) => [
                'offset' => $entry['offset'],
                'datetime' => $entry['datetime'],
                'level' => $entry['level'],
                'env' => $entry['env'],
                'message' => Str::limit($entry['message'], 300),
            ])
            ->values();

        return DataTables::of($entries)
            ->addIndexColumn()
            ->filter(fn () => null) // pencarian sudah dilakukan di atas
            ->editColumn('level', fn ($row) => sprintf(
                '<span class="badge badge-light-%s">%s</span>',
                self::LEVELS[$row['level']] ?? 'dark',
                e(strtoupper($row['level']))
            ))
            ->addColumn('detail', fn ($row) => view('components.views.action', [
                'icon_slot' => 'fa fa-solid fa-magnifying-glass',
                'url_slot' => route('settings.error-logs.detail', [$file, $row['offset']]),
                'isModalSlot' => true,
                'size' => 'mw-950px',
            ])->render())
            ->rawColumns(['level', 'detail'])
            ->toJson();
    }

    public function detail(string $file, int $offset)
    {
        $entry = $this->logService->find($file, $offset);
        abort_if(!$entry, 404);

        return view('settings.error-logs.detail', [
            'entry' => $entry,
            'file' => $file,
        ]);
    }
}
