<?php

namespace App\Http\Controllers;

use App\Services\SparepartUsageService;
use Illuminate\Http\Request;

class MechanicSparepartController extends Controller
{
    public function store(Request $request, SparepartUsageService $service, int $task)
    {
        $input = $request->validate(['id_sparepart' => 'required|integer|min:1', 'jumlah' => 'required|integer|min:1|max:100000']);
        $service->change($request->user(), $task, null, $input['id_sparepart'], $input['jumlah']);

        return to_route('dashboard.mekanik.tasks.show', $task)->with('success', 'Sparepart ditambahkan; stok dan total biaya diperbarui.');
    }

    public function update(Request $request, SparepartUsageService $service, int $task, int $line)
    {
        $input = $request->validate(['jumlah' => 'required|integer|min:1|max:100000']);
        $service->change($request->user(), $task, $line, null, $input['jumlah']);

        return to_route('dashboard.mekanik.tasks.show', $task)->with('success', 'Jumlah sparepart diperbarui.');
    }

    public function destroy(Request $request, SparepartUsageService $service, int $task, int $line)
    {
        $service->change($request->user(), $task, $line, null, 0);

        return to_route('dashboard.mekanik.tasks.show', $task)->with('success','Sparepart dihapus dan stok dikembalikan.');
    }
}
