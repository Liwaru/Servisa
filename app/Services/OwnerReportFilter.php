<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OwnerReportFilter
{
    public CarbonImmutable $start;

    public CarbonImmutable $end;

    public string $period;

    public string $group;

    public string $search;

    public function __construct(Request $request, bool $dashboard = false)
    {
        $data = $request->validate([
            'period' => 'sometimes|in:today,week,month,year,custom,trend',
            'group' => 'sometimes|in:daily,weekly,monthly,yearly',
            'start_date' => 'required_if:period,custom|nullable|date_format:Y-m-d',
            'end_date' => 'required_if:period,custom|nullable|date_format:Y-m-d|after_or_equal:start_date',
            'search' => 'nullable|string|max:100',
        ], [
            'start_date.required_if' => 'Isi tanggal mulai untuk periode khusus.',
            'end_date.required_if' => 'Isi tanggal akhir untuk periode khusus.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
            '*.date_format' => 'Gunakan tanggal yang valid dengan format tahun-bulan-tanggal.',
            '*.in' => 'Pilihan periode atau grafik tidak valid.',
        ]);
        $this->period = $data['period'] ?? ($dashboard ? 'trend' : 'month');
        $this->group = $data['group'] ?? 'monthly';
        $this->search = trim($data['search'] ?? '');
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $this->end = $today->endOfDay();
        $this->start = match ($this->period) {
            'today' => $today,
            'week' => $today->startOfWeek(),
            'month' => $today->startOfMonth(),
            'year' => $today->startOfYear(),
            'custom' => CarbonImmutable::parse($data['start_date'], 'Asia/Jakarta')->startOfDay(),
            default => match ($this->group) {
                'daily' => $today->subDays(29),
                'weekly' => $today->startOfWeek()->subWeeks(11),
                'yearly' => $today->startOfYear()->subYears(4),
                default => $today->startOfMonth()->subMonths(11),
            },
        };
        $this->end = match ($this->period) {
            'week' => $today->endOfWeek(), 'month' => $today->endOfMonth(),
            'year' => $today->endOfYear(),
            'custom' => CarbonImmutable::parse($data['end_date'], 'Asia/Jakarta')->endOfDay(),
            default => $this->end,
        };
        if ($this->start->diffInDays($this->end) > 1827 || $this->start->year < 2000 || $this->end->year > $today->year + 1) {
            throw ValidationException::withMessages(['end_date' => 'Pilih periode maksimal 5 tahun, mulai tahun 2000 hingga tahun depan.']);
        }
    }

    public function scope($query, $column)
    {
        return $query->where($column, '>=', $this->start->utc()->format('Y-m-d H:i:s'))
            ->where($column, '<', $this->end->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s'));
    }

    public function label(): string
    {
        return $this->start->locale('id')->translatedFormat('j F Y').' – '.$this->end->locale('id')->translatedFormat('j F Y').' (WIB)';
    }

    public function query(): array
    {
        return ['period' => $this->period, 'group' => $this->group, 'start_date' => $this->start->toDateString(), 'end_date' => $this->end->toDateString(), 'search' => $this->search];
    }
}
