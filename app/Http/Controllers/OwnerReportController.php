<?php

namespace App\Http\Controllers;

use App\Services\OwnerReportExport;
use App\Services\OwnerReportFilter;
use App\Services\OwnerReportService;
use Illuminate\Http\Request;

class OwnerReportController extends Controller
{
    public function dashboard(Request $request, OwnerReportService $service)
    {
        $filter = new OwnerReportFilter($request, true);
        $revenue = $service->summary('pendapatan', $filter);
        $orders = $service->summary('servis', $filter);
        $customers = $service->summary('pelanggan', $filter);

        return response()->view('owner.dashboard', [
            'title' => 'Dashboard Pemilik', 'type' => null, 'filter' => $filter, 'service' => $service,
            'summary' => ['Total Pendapatan' => $revenue['Total Pendapatan'], 'Total Servis' => $orders['Total Servis'], 'Total Pelanggan Terdaftar' => $customers['Total Pelanggan Terdaftar'], 'Servis Selesai' => $orders['Servis Selesai']],
            'charts' => [$service->chart('pendapatan', $filter), $service->chart('servis', $filter)],
            'recentServices' => $service->rows('servis', $filter)->limit(5)->get(),
            'recentPayments' => $service->rows('pendapatan', $filter)->limit(5)->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $request, string $type, OwnerReportService $service)
    {
        $filter = new OwnerReportFilter($request);

        return response()->view('owner.report', [
            'title' => OwnerReportService::TITLES[$type], 'type' => $type, 'filter' => $filter, 'service' => $service,
            'summary' => $service->summary($type, $filter), 'charts' => [$service->chart($type, $filter)],
            'rows' => $service->rows($type, $filter)->paginate(15)->withQueryString(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, string $type, string $format, OwnerReportService $service, OwnerReportExport $export)
    {
        $filter = new OwnerReportFilter($request);
        $query = $service->rows($type, $filter);
        // Synchronous dev export: explicit cap, never silently truncate the selected report.
        abort_if((clone $query)->count() > 5000, 422, 'Data melebihi 5.000 baris. Persempit periode atau pencarian untuk ekspor.');
        $data = ['title' => OwnerReportService::TITLES[$type], 'type' => $type, 'filter' => $filter, 'service' => $service,
            'summary' => $service->summary($type, $filter), 'rows' => $query->get()];
        if ($format === 'print') {
            return response()->view('owner.print', $data)->header('Cache-Control', 'private, no-store');
        }
        $path = tempnam(sys_get_temp_dir(), 'servisa-owner-');
        try {
            $export->write($format, $path, $data, $service);
        } catch (\Throwable $exception) {
            if (is_file($path)) {
                unlink($path);
            } throw $exception;
        }
        $mime = $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

        return response()->download($path, 'laporan-'.$type.'-'.$filter->start->toDateString().'-'.$filter->end->toDateString().'.'.$format,
            ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'])->deleteFileAfterSend(true);
    }
}
