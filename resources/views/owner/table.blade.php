<div class="table-scroll"><table><thead><tr>@foreach($service->columns($tableType ?? $type) as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead><tbody>
@forelse($tableRows ?? $rows as $row)<tr>@foreach($service->cells($tableType ?? $type, $row) as $index => $value)<td>{{ $index === $service->moneyColumn($tableType ?? $type) ? \App\Support\OrderDisplay::money($value) : $value }}</td>@endforeach</tr>@empty<tr><td class="empty" colspan="{{ count($service->columns($tableType ?? $type)) }}">Tidak ada data pada periode ini.</td></tr>@endforelse
</tbody></table></div>
