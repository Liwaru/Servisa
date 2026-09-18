<?php

namespace App\Http\Controllers;

use App\Models\Sparepart;
use App\Services\MechanicTaskService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MechanicTaskController extends Controller
{
    public function index(Request $request, MechanicTaskService $service)
    {
        $input = $request->validate(['filter' => ['sometimes', Rule::in(array_keys(MechanicTaskService::FILTERS))], 'q' => ['nullable', 'string', 'max:100']]);
        $filter = $input['filter'] ?? 'semua';
        $query = $input['q'] ?? '';

        return view('mechanic.index', ['tasks' => $service->listing($request->user(), $filter, $query), 'stats' => $service->stats($request->user()), 'filter' => $filter, 'query' => $query]);
    }

    public function show(Request $request, MechanicTaskService $service, int $task)
    {
        $assignment = $service->detail($request->user(), $task);

        $editable = $assignment->status === 'diterima' && in_array($assignment->servis->status_servis, ['pemeriksaan', 'dalam_perbaikan']) && $assignment->servis->status_pembayaran === 'belum_dibayar';

        return view('mechanic.show', ['task' => $assignment, 'order' => $assignment->servis, 'next' => MechanicTaskService::next($assignment), 'partsEditable' => $editable,
            'availableParts' => $editable ? Sparepart::where('status', 'aktif')->whereIn('jenis_kendaraan', [$assignment->servis->kendaraan->jenis_kendaraan, 'semua'])->orderBy('nama_sparepart')->get() : collect()]);
    }

    public function accept(Request $request, MechanicTaskService $service, int $task)
    {
        $service->accept($request->user(), $task);

        return to_route('dashboard.mekanik.tasks.show', $task)->with('success', 'Tugas diterima. Silakan mulai pekerjaan sesuai tahapnya.');
    }

    public function update(Request $request, MechanicTaskService $service, int $task)
    {
        $input = $request->validate(['target' => ['required', Rule::in([...array_keys(MechanicTaskService::ACTIONS), 'catatan'])], 'expected_status' => ['sometimes', 'string', 'max:40']]);
        $service->update($request->user(), $task, $input['target'], $request->only(['hasil_pemeriksaan', 'catatan_mekanik', 'expected_status']));

        return to_route('dashboard.mekanik.tasks.show', $task)->with('success', $input['target'] === 'catatan' ? 'Catatan pekerjaan tersimpan.' : 'Status servis berhasil diperbarui.');
    }
}
