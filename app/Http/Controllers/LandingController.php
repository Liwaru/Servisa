<?php

namespace App\Http\Controllers;

use App\Models\Layanan;
use App\Models\Servis;
use App\Models\User;

class LandingController extends Controller
{
    public function __invoke(): \Illuminate\View\View
    {
        return view('landing', [
            'completedCount' => Servis::where('data_origin', 'operational')->whereHas('pelanggan', fn ($q) => $q->where('data_origin', 'operational'))->where('status_servis', 'selesai')->count(),
            'mechanicCount' => User::where('data_origin', 'operational')->where('level', 2)->where('status_akun', 'aktif')->count(),
            'catalog' => Layanan::where('status', 'aktif')->orderBy('nama_layanan')->get(),
        ]);
    }
}
