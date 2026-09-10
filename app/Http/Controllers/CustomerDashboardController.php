<?php

namespace App\Http\Controllers;

use App\Services\CustomerDashboardData;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerDashboardController extends Controller
{
    public function index(Request $request, CustomerDashboardData $data): View
    {
        return view('customer.dashboard', $this->viewData($request, $data, 'beranda'));
    }

    public function section(Request $request, CustomerDashboardData $data, string $section): View
    {
        $viewData = $this->viewData($request, $data, $section);
        $viewData['sectionTitle'] = collect($viewData['navigation'])->firstWhere(0, $section)[2] ?? 'Pencarian';
        $viewData['query'] = mb_substr((string) $request->query('q', ''), 0, 100);
        if ($section === 'kendaraan') {
            $request->validate(['edit' => ['nullable', 'integer', 'min:1']]);
            $viewData['allVehicles'] = $request->user()->kendaraan()->orderByDesc('created_at')->orderByDesc('id_kendaraan')->paginate(10);
            $viewData['editingVehicle'] = $request->filled('edit')
                ? $request->user()->kendaraan()->findOrFail($request->query('edit')) : null;

            return view('customer.vehicles', $viewData);
        }
        $viewData['searchResults'] = collect($viewData['services'])->filter(fn ($service) => str_contains(mb_strtolower($service['name']), mb_strtolower($viewData['query']))
        );

        return view('customer.section', $viewData);
    }

    private function viewData(Request $request, CustomerDashboardData $data, string $active): array
    {
        $user = $request->user();
        $displayName = $user->display_name;
        $initials = mb_strtoupper(mb_substr($displayName, 0, 1));

        return [...$data->get($user), 'displayName' => $displayName, 'initials' => $initials, 'activePage' => $active];
    }
}
