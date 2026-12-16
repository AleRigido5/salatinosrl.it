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
        Eff: giornate effettive, calcolate dalle presenze. Totali: B.Paga = giornate da busta paga, Eff. = giornate effettive. Le celle grigie non hanno un'assunzione attiva in quel mese.
    </p>

    <style>
        .yearly-table { table-layout: fixed; width: 100%; font-size: 11px; }
        .yearly-table th, .yearly-table td { overflow: hidden; }
        .yearly-table thead th { position: sticky; background: #f9fafb; z-index: 5; }
        .yearly-table thead tr:first-child th { top: 0; }
        .yearly-table thead tr:nth-child(2) th { top: 27px; background: #f3f4f6; }
        .payroll-input { -moz-appearance: textfield; padding-left: 0; padding-right: 0; min-width: 0; }
        .payroll-input::-webkit-outer-spin-button,
        .payroll-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    </style>
    <div class="bg-white rounded-lg shadow border border-gray-200">
        <table class="yearly-table border-collapse">
            <colgroup>
                <col style="width: 150px;">
                @for($i = 0; $i < 12 * (count($columns) + 1); $i++)
                    <col>
                @endfor
                <col style="width: 62px;">
                <col style="width: 62px;">
            </colgroup>
            <thead>
                <tr class="bg-gray-50">
                    <th rowspan="2" class="px-2 py-1.5 text-left font-bold text-gray-700 uppercase border-r border-gray-300">Nome</th>
                    @foreach($months as $name)
                        <th colspan="{{ count($columns) + 1 }}" class="px-0 py-1.5 text-center font-bold text-gray-700 border-l border-gray-300">{{ $name }}</th>
                    @endforeach
                    <th colspan="2" class="px-0 py-1.5 text-center font-bold text-gray-800 border-l-2 border-gray-400">Totali</th>
                </tr>
                <tr class="bg-gray-100">
                    @foreach($months as $name)
                        @foreach($columns as $ow => $label)
                            <th class="px-0 py-1 text-center font-semibold text-gray-700 {{ $loop->first ? 'border-l border-gray-300' : '' }}">{{ $label }}</th>
                        @endforeach
                        <th class="px-0 py-1 text-center font-semibold text-gray-500">Eff</th>
                    @endforeach
                    <th class="px-0 py-1 text-center font-semibold text-gray-700 border-l-2 border-gray-400">B.Paga</th>
                    <th class="px-0 py-1 text-center font-semibold text-gray-700">Eff.</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr class="border-t border-gray-200 hover:bg-gray-50" data-staff="{{ $row['id'] }}">
                        <td class="px-2 py-1 font-medium text-gray-800 whitespace-nowrap truncate border-r border-gray-300 bg-white" title="{{ $row['nome'] }}">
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
                                               class="payroll-input w-full text-center py-1 border-0 bg-transparent focus:bg-lime-50 focus:ring-1 focus:ring-lime-500">
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-0 py-1 text-center text-gray-600 {{ $row['cells'][$m]['eff'] ? 'font-semibold' : 'text-gray-300' }}">
                                {{ $row['cells'][$m]['eff'] ?: '' }}
                            </td>
                        @endfor
                        <td class="px-0 py-1 text-center font-bold border-l-2 border-gray-400 row-tot-bp">{{ $row['tot_bp'] }}</td>
                        <td class="px-0 py-1 text-center font-bold">{{ $row['tot_eff'] }}</td>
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
