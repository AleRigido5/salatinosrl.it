{{-- resources/views/admin/staff/attendance/yearly.blade.php --}}
@extends('admin.layouts.app')

@section('title', 'Presenze annuali')

@section('content')
<div class="p-4">

    {{-- HEADER --}}
    <div class="flex justify-between items-center mb-4">
        <h1 class="text-xl font-bold text-gray-800 flex items-center gap-2">
            <i class="fas fa-calendar-alt text-lime-600"></i>
            PRESENZE ANNUALI {{ $year }}
        </h1>
        <div class="flex items-center gap-2">
            <a href="{{ route('admin.staff.attendance.yearly', ['year' => $year - 1]) }}"
               class="bg-white border border-gray-300 hover:bg-gray-50 px-3 py-2 rounded-lg text-sm"><i class="fas fa-chevron-left"></i></a>
            <span class="px-2 font-semibold text-gray-700">{{ $year }}</span>
            <a href="{{ route('admin.staff.attendance.yearly', ['year' => $year + 1]) }}"
               class="bg-white border border-gray-300 hover:bg-gray-50 px-3 py-2 rounded-lg text-sm"><i class="fas fa-chevron-right"></i></a>
            <a href="{{ route('admin.staff.attendance.index') }}"
               class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-2 rounded-lg text-sm flex items-center gap-1.5 transition-colors">
                <i class="fas fa-arrow-left"></i> Presenze mensili
            </a>
        </div>
    </div>

    <p class="text-xs text-gray-500 mb-3">
        {{ implode(' · ', array_map(fn($l) => $l, $columns)) }}: giornate da busta paga (inserite a mano).
        Eff: giornate effettive, calcolate dalle presenze. Le celle grigie non hanno un'assunzione attiva in quel mese.
    </p>

    <div class="bg-white rounded-lg shadow border border-gray-200 overflow-x-auto">
        <table class="border-collapse text-xs" style="min-width: max-content; width: 100%;">
            <thead>
                <tr class="bg-gray-50">
                    <th rowspan="2" class="px-3 py-2 text-left font-bold text-gray-700 uppercase border-r border-gray-300 sticky left-0 bg-gray-50 z-10">Nome</th>
                    @foreach($months as $name)
                        <th colspan="{{ count($columns) + 1 }}" class="px-2 py-1.5 text-center font-bold text-gray-700 border-l border-gray-300">{{ $name }}</th>
                    @endforeach
                    <th colspan="2" class="px-2 py-1.5 text-center font-bold text-gray-800 border-l-2 border-gray-400">Totali</th>
                </tr>
                <tr class="bg-gray-100">
                    @foreach($months as $name)
                        @foreach($columns as $ow => $label)
                            <th class="px-1 py-1 text-center font-semibold text-gray-700 w-10 {{ $loop->first ? 'border-l border-gray-300' : '' }}">{{ $label }}</th>
                        @endforeach
                        <th class="px-1 py-1 text-center font-semibold text-gray-500 w-10">Eff</th>
                    @endforeach
                    <th class="px-2 py-1 text-center font-semibold text-gray-700 border-l-2 border-gray-400">da B.Paga</th>
                    <th class="px-2 py-1 text-center font-semibold text-gray-700">Effettive</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr class="border-t border-gray-200 hover:bg-gray-50" data-staff="{{ $row['id'] }}">
                        <td class="px-3 py-1.5 font-medium text-gray-800 whitespace-nowrap border-r border-gray-300 sticky left-0 bg-white">
                            {{ strtoupper($row['nome']) }}
                        </td>
                        @for($m = 1; $m <= 12; $m++)
                            @foreach($columns as $ow => $label)
                                @php
                                    $value = $row['cells'][$m][$ow];
                                    $active = $row['applicable'][$ow][$m] || $value !== null;
                                @endphp
                                <td class="p-0 text-center {{ $loop->first ? 'border-l border-gray-300' : '' }} {{ $active ? '' : 'bg-gray-300' }}">
                                    @if($active)
                                        <input type="number" min="0" max="31"
                                               value="{{ $value }}"
                                               {{ $canEdit ? '' : 'disabled' }}
                                               data-staff="{{ $row['id'] }}" data-ownership="{{ $ow }}" data-mese="{{ $m }}"
                                               data-original="{{ $value }}"
                                               class="payroll-input w-10 text-center py-1 border-0 bg-transparent focus:bg-lime-50 focus:ring-1 focus:ring-lime-500">
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-1 py-1.5 text-center text-gray-600 {{ $row['cells'][$m]['eff'] ? 'font-semibold' : 'text-gray-300' }}">
                                {{ $row['cells'][$m]['eff'] ?: '' }}
                            </td>
                        @endfor
                        <td class="px-2 py-1.5 text-center font-bold border-l-2 border-gray-400 row-tot-bp">{{ $row['tot_bp'] }}</td>
                        <td class="px-2 py-1.5 text-center font-bold">{{ $row['tot_eff'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ 1 + 12 * (count($columns) + 1) + 2 }}" class="text-center py-8 text-gray-500">Nessun dipendente con assunzioni o presenze nel {{ $year }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($canEdit)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const url = @json(route('admin.staff.attendance.yearly.save'));
    const token = @json(csrf_token());
    const year = {{ $year }};

    function updateRowTotal(tr) {
        let sum = 0;
        tr.querySelectorAll('.payroll-input').forEach(i => { sum += parseInt(i.value || 0, 10); });
        tr.querySelector('.row-tot-bp').textContent = sum;
    }

    document.querySelectorAll('.payroll-input').forEach(function (input) {
        input.addEventListener('change', function () {
            const raw = input.value.trim();
            if (raw === (input.dataset.original || '')) return;

            fetch(url, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
                body: JSON.stringify({
                    id_staff: input.dataset.staff,
                    id_ownership: input.dataset.ownership,
                    anno: year,
                    mese: input.dataset.mese,
                    giornate: raw === '' ? null : parseInt(raw, 10),
                })
            })
            .then(r => r.json().then(j => ({ok: r.ok, j})))
            .then(({ok, j}) => {
                if (!ok || !j.success) throw new Error(j.message || 'Errore nel salvataggio');
                input.dataset.original = raw;
                input.classList.add('bg-green-100');
                setTimeout(() => input.classList.remove('bg-green-100'), 800);
                updateRowTotal(input.closest('tr'));
            })
            .catch(err => {
                input.classList.add('bg-red-100');
                alert(err.message);
            });
        });
    });
});
</script>
@endif
@endsection
