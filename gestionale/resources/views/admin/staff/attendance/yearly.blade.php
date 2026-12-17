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
        Eff: giornate effettive, calcolate dalle presenze salvate nelle pagine mensili (escluse domeniche, festivi, assenze e giorni fuori assunzione). Totali: B.Paga = giornate da busta paga, Eff. = giornate effettive. Le celle grigie non hanno un'assunzione attiva in quel mese. Doppio clic su una cella SS/Agr per inserire valore busta paga, trattenute e contributo (il triangolino verde indica che ci sono già degli importi).
    </p>

    <style>
        .yearly-table { table-layout: fixed; width: 100%; font-size: 11px; }
        .yearly-table th, .yearly-table td { overflow: hidden; }
        .yearly-table thead th { position: sticky; background: #f9fafb; z-index: 5; }
        .yearly-table thead tr:first-child th { top: 0; }
        .yearly-table thead tr:nth-child(2) th { top: 27px; background: #f3f4f6; }
        .has-importi { position: relative; }
        .has-importi::after { content: ''; position: absolute; top: 0; right: 0; border-top: 7px solid #65a30d; border-left: 7px solid transparent; pointer-events: none; }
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
                    <tr class="border-t border-gray-200 hover:bg-gray-50" data-staff="{{ $row['id'] }}" data-nome="{{ $row['nome'] }}">
                        <td class="px-2 py-1 font-medium text-gray-800 whitespace-nowrap truncate border-r border-gray-300 bg-white" title="{{ $row['nome'] }}">
                            {{ strtoupper($row['nome']) }}
                        </td>
                        @for($m = 1; $m <= 12; $m++)
                            @foreach($columns as $ow => $label)
                                @php
                                    $value = $row['cells'][$m][$ow];
                                    $active = $row['applicable'][$ow][$m] || $value !== null;
                                    $pf = $payrollFull[$row['id']][$ow][$m] ?? null;
                                    $hasImporti = $pf && ($pf['valore_busta_paga'] !== null || $pf['trattenute'] !== null || $pf['contributo'] !== null);
                                @endphp
                                <td class="p-0 text-center {{ $loop->first ? 'border-l border-gray-300' : '' }} {{ $active ? '' : 'bg-gray-300' }} {{ $hasImporti ? 'has-importi' : '' }}">
                                    @if($active)
                                        <input type="number" min="0" max="31"
                                               value="{{ $value }}"
                                               {{ $canEdit ? '' : 'disabled' }}
                                               data-staff="{{ $row['id'] }}" data-ownership="{{ $ow }}" data-mese="{{ $m }}"
                                               data-original="{{ $value }}"
                                               title="Doppio clic per i dettagli (valore, trattenute, contributo)"
                                               class="payroll-input w-full text-center py-1 border-0 bg-transparent focus:bg-lime-50 focus:ring-1 focus:ring-lime-500">
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-0 py-1 text-center text-gray-600 {{ $row['cells'][$m]['eff'] ? 'font-semibold' : 'text-gray-300' }}">
                                {{ $row['cells'][$m]['eff'] ?: ($row['eff_show'][$m] ? '0' : '') }}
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
{{-- FINESTRELLA DETTAGLIO BUSTA PAGA (doppio clic su una cella SS / Agr) --}}
<div id="payrollModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-500 bg-opacity-75">
    <div class="bg-white rounded-lg shadow-xl p-5 w-full max-w-sm">
        <div class="flex justify-between items-start mb-3">
            <div>
                <h3 class="font-bold text-gray-900" id="pmTitle">Busta paga</h3>
                <p class="text-xs text-gray-500" id="pmSubtitle"></p>
            </div>
            <button type="button" id="pmClose" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times text-lg"></i></button>
        </div>
        <div class="space-y-3 text-sm">
            <label class="block">
                <span class="text-xs font-medium text-gray-500">Giornate da busta paga</span>
                <input type="number" min="0" max="31" id="pmGiornate" class="mt-1 w-full border border-gray-300 rounded-md px-2 py-1.5 focus:ring-2 focus:ring-lime-500 focus:outline-none">
            </label>
            <label class="block">
                <span class="text-xs font-medium text-gray-500">Valore busta paga (€)</span>
                <input type="text" inputmode="decimal" id="pmValore" placeholder="0,00" class="mt-1 w-full border border-gray-300 rounded-md px-2 py-1.5 focus:ring-2 focus:ring-lime-500 focus:outline-none">
            </label>
            <label class="block">
                <span class="text-xs font-medium text-gray-500">Trattenute (€)</span>
                <input type="text" inputmode="decimal" id="pmTrattenute" placeholder="0,00" class="mt-1 w-full border border-gray-300 rounded-md px-2 py-1.5 focus:ring-2 focus:ring-lime-500 focus:outline-none">
            </label>
            <label class="block">
                <span class="text-xs font-medium text-gray-500">Contributo (€)</span>
                <input type="text" inputmode="decimal" id="pmContributo" placeholder="0,00" class="mt-1 w-full border border-gray-300 rounded-md px-2 py-1.5 focus:ring-2 focus:ring-lime-500 focus:outline-none">
            </label>
        </div>
        <p id="pmError" class="mt-3 text-sm text-red-600 hidden"></p>
        <div class="mt-4 flex justify-end gap-2 border-t pt-3">
            <button type="button" id="pmCancel" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 rounded-md text-sm">Annulla</button>
            <button type="button" id="pmSave" class="px-4 py-2 bg-lime-600 hover:bg-lime-700 text-white rounded-md text-sm">
                <i class="fas fa-check mr-1"></i> Salva
            </button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const url = @json(route('admin.staff.attendance.yearly.save'));
    const token = @json(csrf_token());
    const year = {{ $year }};
    const months = @json($months);
    const ownLabels = @json($ownershipLabels);
    const payrollData = @json($payrollFull);

    const getData = (s, o, m) => (payrollData[s] && payrollData[s][o] && payrollData[s][o][m]) || null;
    const setData = (s, o, m, row) => {
        payrollData[s] = payrollData[s] || {};
        payrollData[s][o] = payrollData[s][o] || {};
        payrollData[s][o][m] = row;
    };
    const hasImporti = r => !!r && (r.valore_busta_paga !== null || r.trattenute !== null || r.contributo !== null);
    const toIt = v => (v === null || v === undefined || v === '') ? '' : String(v).replace('.', ',');

    function updateRowTotal(tr) {
        let sum = 0;
        tr.querySelectorAll('.payroll-input').forEach(i => { sum += parseInt(i.value || 0, 10); });
        tr.querySelector('.row-tot-bp').textContent = sum;
    }

    function refreshCell(input, row) {
        const v = row && row.giornate !== null ? String(row.giornate) : '';
        input.value = v;
        input.dataset.original = v;
        input.closest('td').classList.toggle('has-importi', hasImporti(row));
        updateRowTotal(input.closest('tr'));
    }

    function post(payload) {
        return fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
            body: JSON.stringify(payload)
        }).then(r => r.json().then(j => {
            if (!r.ok || !j.success) {
                const msg = j.message || (j.errors ? Object.values(j.errors)[0][0] : 'Errore nel salvataggio');
                throw new Error(msg);
            }
            return j;
        }));
    }

    // ---- Inserimento veloce delle giornate direttamente nella cella
    document.querySelectorAll('.payroll-input').forEach(function (input) {
        input.addEventListener('change', function () {
            const raw = input.value.trim();
            if (raw === (input.dataset.original || '')) return;

            post({
                id_staff: input.dataset.staff,
                id_ownership: input.dataset.ownership,
                anno: year,
                mese: input.dataset.mese,
                giornate: raw === '' ? null : parseInt(raw, 10),
            })
            .then(j => {
                setData(input.dataset.staff, input.dataset.ownership, input.dataset.mese, j.row);
                refreshCell(input, j.row);
                input.classList.add('bg-green-100');
                setTimeout(() => input.classList.remove('bg-green-100'), 800);
            })
            .catch(err => {
                input.classList.add('bg-red-100');
                alert(err.message);
            });
        });

        // ---- Doppio clic: finestrella con i 4 campi
        input.addEventListener('dblclick', function () { openModal(input); });
    });

    // ---- Finestrella dettaglio
    const modal = document.getElementById('payrollModal');
    const f = {
        giornate: document.getElementById('pmGiornate'),
        valore: document.getElementById('pmValore'),
        trattenute: document.getElementById('pmTrattenute'),
        contributo: document.getElementById('pmContributo'),
    };
    const errBox = document.getElementById('pmError');
    let current = null;

    function openModal(input) {
        const tr = input.closest('tr');
        const m = input.dataset.mese;
        const row = getData(input.dataset.staff, input.dataset.ownership, m);
        current = {input: input, staff: input.dataset.staff, ow: input.dataset.ownership, mese: m};

        document.getElementById('pmTitle').textContent = tr.dataset.nome.toUpperCase();
        document.getElementById('pmSubtitle').textContent = months[m - 1] + ' ' + year + ' · ' + (ownLabels[input.dataset.ownership] || '');
        f.giornate.value = row && row.giornate !== null ? row.giornate : (input.value || '');
        f.valore.value = toIt(row && row.valore_busta_paga);
        f.trattenute.value = toIt(row && row.trattenute);
        f.contributo.value = toIt(row && row.contributo);
        errBox.classList.add('hidden');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        f.giornate.focus();
        f.giornate.select();
    }

    function closeModal() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        current = null;
    }

    function saveModal() {
        if (!current) return;
        const num = el => el.value.trim() === '' ? null : el.value.trim();
        post({
            id_staff: current.staff,
            id_ownership: current.ow,
            anno: year,
            mese: current.mese,
            giornate: f.giornate.value.trim() === '' ? null : parseInt(f.giornate.value, 10),
            valore_busta_paga: num(f.valore),
            trattenute: num(f.trattenute),
            contributo: num(f.contributo),
        })
        .then(j => {
            setData(current.staff, current.ow, current.mese, j.row);
            refreshCell(current.input, j.row);
            closeModal();
        })
        .catch(err => {
            errBox.textContent = err.message;
            errBox.classList.remove('hidden');
        });
    }

    document.getElementById('pmSave').addEventListener('click', saveModal);
    document.getElementById('pmCancel').addEventListener('click', closeModal);
    document.getElementById('pmClose').addEventListener('click', closeModal);
    modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });
    document.addEventListener('keydown', function (e) {
        if (modal.classList.contains('hidden')) return;
        if (e.key === 'Escape') closeModal();
        if (e.key === 'Enter') { e.preventDefault(); saveModal(); }
    });
});
</script>
@endif
@endsection
