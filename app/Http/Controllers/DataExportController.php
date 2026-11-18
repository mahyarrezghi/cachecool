<?php

namespace App\Http\Controllers;

use App\Services\Privacy\DataExporter;
use App\Services\Support\Audit;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DataExportController extends Controller
{
    public function __invoke(Request $request, DataExporter $exporter): BinaryFileResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $path = $exporter->export($request->user());

        Audit::record('privacy.data_exported', $request->user());

        return response()
            ->download($path, 'cachecool-data-'.$request->user()->id.'-'.now()->format('Y-m-d').'.zip')
            ->deleteFileAfterSend(true);
    }
}
