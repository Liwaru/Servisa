<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerVehicleController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $vehicle = $request->user()->kendaraan()->make();
        foreach ($data as $field => $value) {
            $vehicle->$field = $value;
        }
        $vehicle->save();

        return redirect()->route('dashboard.pelanggan.section', 'kendaraan')->with('success', 'Kendaraan berhasil ditambahkan.');
    }

    public function update(Request $request, int $kendaraan): RedirectResponse
    {
        $vehicle = $request->user()->kendaraan()->findOrFail($kendaraan);
        $data = $this->validated($request, $vehicle->id_kendaraan);
        foreach ($data as $field => $value) {
            $vehicle->$field = $value;
        }
        $vehicle->save();

        return redirect()->route('dashboard.pelanggan.section', 'kendaraan')->with('success', 'Kendaraan berhasil diperbarui.');
    }

    private function validated(Request $request, ?int $id = null): array
    {
        if (is_string($request->input('no_polisi'))) {
            $request->merge(['no_polisi' => mb_strtoupper(trim($request->input('no_polisi')))]);
        }

        return $request->validate([
            // The current database enum supports only these two values.
            'jenis_kendaraan' => ['required', Rule::in(['mobil', 'motor'])],
            'merk' => ['required', 'string', 'max:50'],
            'model' => ['required', 'string', 'max:50'],
            'no_polisi' => ['required', 'string', 'max:15', Rule::unique('kendaraan', 'no_polisi')->ignore($id, 'id_kendaraan')],
            'tahun' => ['nullable', 'digits:4', 'integer', 'min:1900', 'max:'.(now()->year + 1)],
            'warna' => ['nullable', 'string', 'max:30'],
        ]);
    }
}
