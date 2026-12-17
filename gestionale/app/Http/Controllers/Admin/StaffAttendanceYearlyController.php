<?php
// app/Http/Controllers/Admin/StaffAttendanceYearlyController.php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffPayrollMonth;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StaffAttendanceYearlyController extends Controller
{
    /**
     * Colonne "assunzione" mostrate per ogni mese: id_proprieta => etichetta.
     * SS = Soc. Agr. Vit. SALATINO S.S. (id 2) | Agr = Agricola Salatino srl (id 5)
     */
    private const COLUMNS = [
        2 => 'SS',
        5 => 'Agr',
    ];

    public function index(Request $request)
    {
        if (!Auth::guard('admin')->user()->hasPermission('view_staff')) {
            abort(403);
        }

        $year = max(2000, min(2100, (int) $request->get('year', now()->year)));
        $yearStart = Carbon::createFromDate($year, 1, 1)->startOfDay();
        $yearEnd   = Carbon::createFromDate($year, 12, 31)->endOfDay();

        $allStaff = Staff::where('valid', 1)
            ->with('expirations')
            ->orderBy('CognomePers')
            ->orderBy('NomePers')
            ->get();

        // Giorni con presenza registrata (su qualunque proprietà), per dipendente: [staff][Y-m-d] => true
        $presentDates = [];
        StaffAttendance::where('is_present', true)
            ->whereBetween('date', [$yearStart->toDateString(), $yearEnd->toDateString()])
            ->get(['id_staff', 'date'])
            ->each(function ($a) use (&$presentDates) {
                $presentDates[$a->id_staff][Carbon::parse($a->date)->toDateString()] = true;
            });

        // Giornate da busta paga (inserite a mano): [staff][ownership][mese]
        $payroll = [];
        $payrollFull = []; // dati completi per la finestrella di dettaglio
        StaffPayrollMonth::where('anno', $year)->get()->each(function ($p) use (&$payroll, &$payrollFull) {
            $payroll[$p->id_staff][$p->id_ownership][$p->mese] = $p->giornate_busta_paga;
            $payrollFull[$p->id_staff][$p->id_ownership][$p->mese] = [
                'giornate'          => $p->giornate_busta_paga,
                'valore_busta_paga' => $p->valore_busta_paga,
                'trattenute'        => $p->trattenute,
                'contributo'        => $p->contributo,
            ];
        });

        $rows = [];
        foreach ($allStaff as $person) {
            $sid = $person->id_personale;

            // Periodi di assunzione del dipendente, per proprietà
            $assunzioni = $person->expirations->filter(function ($e) {
                return $e->table_references === 'staff'
                    && str_contains(strtolower($e->titolo ?? ''), 'assunzione');
            });

            $applicable = []; // [ownership][mese] => bool (c'è un'assunzione attiva in quel mese)
            $hasAssunzioneInYear = false;
            foreach (array_keys(self::COLUMNS) as $ow) {
                for ($m = 1; $m <= 12; $m++) {
                    $mStart = Carbon::createFromDate($year, $m, 1)->startOfMonth();
                    $mEnd   = $mStart->copy()->endOfMonth();
                    $applicable[$ow][$m] = $assunzioni->contains(function ($e) use ($ow, $mStart, $mEnd) {
                        if ((int) $e->id_ownership !== $ow) {
                            return false;
                        }
                        $inizio = $e->data_inizio ? Carbon::parse($e->data_inizio)->startOfDay() : null;
                        $fine   = $e->data_fine ? Carbon::parse($e->data_fine)->endOfDay() : null;
                        return (!$inizio || $inizio->lte($mEnd)) && (!$fine || $fine->gte($mStart));
                    });
                    $hasAssunzioneInYear = $hasAssunzioneInYear || $applicable[$ow][$m];
                }
            }

            // Giornate effettive: stesse regole delle pagine mensili
            $eff = $this->countEffectiveDays($person, $presentDates[$sid] ?? []);

            $hasData = !empty($eff) || !empty($payroll[$sid]);
            if (!$hasAssunzioneInYear && !$hasData) {
                continue;
            }

            $cells = [];
            $effShow = [];
            $totBp = 0;
            $totEff = 0;
            for ($m = 1; $m <= 12; $m++) {
                foreach (array_keys(self::COLUMNS) as $ow) {
                    $v = $payroll[$sid][$ow][$m] ?? null;
                    $cells[$m][$ow] = $v;
                    $totBp += (int) $v;
                }
                $e = $eff[$m] ?? 0;
                $cells[$m]['eff'] = $e;
                $totEff += $e;

                // Mostra anche lo 0 per i mesi già iniziati in cui il dipendente ha un'assunzione
                $effShow[$m] = Carbon::createFromDate($year, $m, 1)->lte(now())
                    && (bool) array_filter(array_map(fn($ow) => $applicable[$ow][$m], array_keys(self::COLUMNS)));
            }

            $rows[] = [
                'id'         => $sid,
                'nome'       => trim(($person->CognomePers ?? '') . ' ' . ($person->NomePers ?? '')),
                'cells'      => $cells,
                'applicable' => $applicable,
                'eff_show'   => $effShow,
                'tot_bp'     => $totBp,
                'tot_eff'    => $totEff,
            ];
        }

        return view('admin.staff.attendance.yearly', [
            'year'    => $year,
            'columns' => self::COLUMNS,
            'rows'    => $rows,
            'months'  => ['Gennaio', 'Febbraio', 'Marzo', 'Aprile', 'Maggio', 'Giugno',
                          'Luglio', 'Agosto', 'Settembre', 'Ottobre', 'Novembre', 'Dicembre'],
            'canEdit' => Auth::guard('admin')->user()->hasPermission('edit_staff'),
            'payrollFull' => $payrollFull,
            'ownershipLabels' => self::COLUMNS,
        ]);
    }

    /**
     * Festivi nazionali fissi (formato m-d), gli stessi della pagina presenze mensile.
     */
    private const FESTIVI = ['01-01', '01-06', '04-25', '05-01', '06-02', '08-15', '11-01', '12-08', '12-25', '12-26'];

    /**
     * Conta le giornate effettive per mese, con le stesse regole delle pagine mensili:
     * un giorno con presenza conta solo se NON è domenica o festivo, cade in un periodo di
     * assunzione (se il dipendente non ha assunzioni vale sempre) e non è coperto da
     * malattia, ferie, permesso o assenza.
     *
     * @param array $presentDates  ['Y-m-d' => true, ...]
     * @return array [mese => numero giornate]
     */
    private function countEffectiveDays($person, array $presentDates): array
    {
        if (empty($presentDates)) {
            return [];
        }

        $periodi = [];
        $assenze = [];
        foreach ($person->expirations as $e) {
            if ($e->table_references !== 'staff') {
                continue;
            }
            $titolo = strtolower($e->titolo ?? '');
            if (str_contains($titolo, 'assunzione')) {
                $periodi[] = [
                    $e->data_inizio ? Carbon::parse($e->data_inizio)->startOfDay() : null,
                    $e->data_fine ? Carbon::parse($e->data_fine)->endOfDay() : null,
                ];
            }
            foreach (['malattia', 'ferie', 'permesso', 'assenza'] as $tipo) {
                if (str_contains($titolo, $tipo) && $e->data_inizio && $e->data_fine) {
                    $assenze[] = [
                        Carbon::parse($e->data_inizio)->toDateString(),
                        Carbon::parse($e->data_fine)->toDateString(),
                    ];
                    break;
                }
            }
        }

        $count = [];
        foreach (array_keys($presentDates) as $dk) {
            $d = Carbon::parse($dk)->startOfDay();

            if ($d->isSunday() || in_array($d->format('m-d'), self::FESTIVI, true)) {
                continue;
            }

            if (!empty($periodi)) {
                $inAssunzione = false;
                foreach ($periodi as [$inizio, $fine]) {
                    if (($inizio && $d->lt($inizio)) || ($fine && $d->gt($fine))) {
                        continue;
                    }
                    $inAssunzione = true;
                    break;
                }
                if (!$inAssunzione) {
                    continue;
                }
            }

            foreach ($assenze as [$di, $df]) {
                if ($di <= $dk && $df >= $dk) {
                    continue 2;
                }
            }

            $count[$d->month] = ($count[$d->month] ?? 0) + 1;
        }

        return $count;
    }

    /**
     * Salva una cella (dipendente / proprietà / mese).
     * Aggiorna solo i campi presenti nella richiesta: l'inserimento veloce nella cella invia
     * solo "giornate", la finestrella di dettaglio invia anche valore, trattenute e contributo.
     */
    public function save(Request $request)
    {
        if (!Auth::guard('admin')->user()->hasPermission('edit_staff')) {
            return response()->json(['success' => false, 'message' => 'Permessi insufficienti'], 403);
        }

        // Importi: accetta anche la virgola decimale (es. "1250,50")
        foreach (['valore_busta_paga', 'trattenute', 'contributo'] as $f) {
            if ($request->filled($f) && is_string($request->input($f))) {
                $request->merge([$f => str_replace(',', '.', trim($request->input($f)))]);
            }
        }

        $data = $request->validate([
            'id_staff'          => 'required|integer',
            'id_ownership'      => ['required', 'integer', Rule::in(array_keys(self::COLUMNS))],
            'anno'              => 'required|integer|between:2000,2100',
            'mese'              => 'required|integer|between:1,12',
            'giornate'          => 'nullable|integer|between:0,31',
            'valore_busta_paga' => 'nullable|numeric|min:0|max:99999999',
            'trattenute'        => 'nullable|numeric|min:0|max:99999999',
            'contributo'        => 'nullable|numeric|min:0|max:99999999',
        ]);

        $userId = Auth::guard('admin')->id();
        $key = [
            'id_staff'     => $data['id_staff'],
            'id_ownership' => $data['id_ownership'],
            'anno'         => $data['anno'],
            'mese'         => $data['mese'],
        ];

        // nome campo nella richiesta => colonna nel database
        $map = [
            'giornate'          => 'giornate_busta_paga',
            'valore_busta_paga' => 'valore_busta_paga',
            'trattenute'        => 'trattenute',
            'contributo'        => 'contributo',
        ];

        $row = StaffPayrollMonth::where($key)->first();

        $fields = [];
        foreach ($map as $input => $column) {
            if ($request->exists($input)) {
                $fields[$column] = $data[$input] ?? null;
            }
        }

        // Cella svuotata e nessuna riga esistente: non c'è nulla da salvare
        if (!$row && collect($fields)->filter(fn($v) => $v !== null)->isEmpty()) {
            return response()->json(['success' => true, 'row' => $this->rowPayload(null)]);
        }

        $row = $row ?: new StaffPayrollMonth($key + ['created_by' => $userId]);
        foreach ($fields as $column => $value) {
            $row->{$column} = $value;
        }
        $row->updated_by = $userId;

        // Tutti i campi vuoti: elimino la riga
        if ($row->giornate_busta_paga === null && $row->valore_busta_paga === null
            && $row->trattenute === null && $row->contributo === null) {
            if ($row->exists) {
                $row->delete();
            }
            return response()->json(['success' => true, 'row' => $this->rowPayload(null)]);
        }

        $row->save();

        return response()->json(['success' => true, 'row' => $this->rowPayload($row)]);
    }

    private function rowPayload(?StaffPayrollMonth $row): array
    {
        return [
            'giornate'          => $row?->giornate_busta_paga,
            'valore_busta_paga' => $row?->valore_busta_paga,
            'trattenute'        => $row?->trattenute,
            'contributo'        => $row?->contributo,
        ];
    }
}
