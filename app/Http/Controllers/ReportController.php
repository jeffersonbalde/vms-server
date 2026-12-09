<?php

namespace App\Http\Controllers;

use App\Enums\Report;
use App\Http\Requests\ReportRequest;
use App\Models\ActivityLog;
use App\Services\MasterList;
use App\Services\ReportBuilder;
use App\Services\Spreadsheet;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /** The rows shown before a report is copied. */
    private const PREVIEW_ROWS = 10;

    public function index(ReportRequest $request, ReportBuilder $builder): Response
    {
        $filters = $request->filters();

        return Inertia::render('reports/index', [
            'filters' => [...$filters, 'report' => $filters['report']->value],
            'reports' => array_map(fn (Report $report): array => [
                'value' => $report->value,
                'title' => $report->title(),
                'description' => $report->description(),
                'usesArea' => $report->usesArea(),
            ], Report::availableTo($request->user())),
            'options' => $builder->places($filters),
            'preview' => $builder->table($filters['report'], $filters, self::PREVIEW_ROWS),
        ]);
    }

    /**
     * A whole report as rows for pasting into a spreadsheet. Every copy is
     * written to the history, because it takes data out of the system.
     */
    public function copy(ReportRequest $request, ReportBuilder $builder): JsonResponse
    {
        $filters = $request->filters();
        $table = $builder->table($filters['report'], $filters, MasterList::COPY_LIMIT);
        $rows = array_map(fn (array $row): array => array_map(Spreadsheet::cell(...), $row), $table['rows']);
        $copied = count($rows);

        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'description' => "Copied {$copied} rows of the {$filters['report']->title()} report",
        ]);

        return response()->json([
            'header' => $table['header'],
            'rows' => $rows,
            'truncated' => $table['total'] > $copied,
        ]);
    }
}
