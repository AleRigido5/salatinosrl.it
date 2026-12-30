<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\CostCenter;
use App\Models\Ownership;
use App\Models\Entity;
use App\Models\Activity;
use App\Models\InvoiceRow;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CostCentersTable extends Component
{
    use WithPagination;

    public $search = '';
    public $referenceFilter = '';
    public $statusFilter = '';
    public $typeFilter = '';
    public $perPage = 15;
    public $sortField = 'id';
    public $sortDirection = 'asc';
    
    // Modal visualizzazione semplice
    public $showViewModal = false;
    public $viewingCostCenter = null;

    // ==================== MODAL DETTAGLIO CENTRO DI COSTO ====================
    public $showDetailModal = false;
    public $detailCostCenter = null;
    public $detailDateFrom = '';
    public $detailDateTo = '';
    
    protected $queryString = ['search', 'referenceFilter', 'statusFilter', 'typeFilter', 'sortField', 'sortDirection'];
    protected $paginationTheme = 'tailwind';
    
    protected $listeners = [
        'dateRangeUpdated' => 'updateDetailDateRange',
    ];
    
    // ==================== PROPRIETÀ ====================
    
    public function getReferenceTypesProperty()
    {
        return [
            '' => 'Tutti i tipi',
            'ownership' => 'Proprietà',
            'entities' => 'Clienti/Fornitori'
        ];
    }
    
    public function getStatusesProperty()
    {
        return [
            '' => 'Tutti gli stati',
            '1' => 'Attivi',
            '0' => 'Disattivi'
        ];
    }
    
    public function getReferenceListProperty()
    {
        $ownerships = Ownership::all();
        $entities = Entity::where('valid', 1)->get();
        
        $list = [];
        
        foreach ($ownerships as $ownership) {
            $name = $ownership->RagAbbrev ?? $ownership->Rag_Soc_intest ?? 'Proprietà ' . $ownership->id_proprieta;
            $list['ownership_' . $ownership->id_proprieta] = '[PROP] ' . $name;
        }
        
        foreach ($entities as $entity) {
            $name = $entity->ragione_sociale ?? ($entity->nome . ' ' . $entity->cognome);
            $list['entities_' . $entity->id] = '[CLI/FOR] ' . $name;
        }
        
        return $list;
    }
    
    // ==================== QUERY ====================
    
    public function getCostCentersProperty()
    {
        $orderByMap = [
            'id' => 'id',
            'nome' => 'Nome',
            'contrada' => 'Contrada',
            'localita' => 'Localita',
            'coltura' => 'Coltura',
            'superficie' => 'Superficie',
            'costo_h' => 'CostoH',
            'num_h' => 'NumH',
            'competenza' => 'Competenza',
            'valid' => 'valid'
        ];
        
        $query = $this->buildQuery();
        $query->orderBy($orderByMap[$this->sortField] ?? 'id', $this->sortDirection);
        
        $results = $query->paginate($this->perPage);
        
        foreach ($results as $center) {
            if ($center->table_references === 'ownership') {
                $center->load('ownership');
            } elseif ($center->table_references === 'entities') {
                $center->load('entity');
            }
        }
        
        return $results;
    }

    /**
     * Query con i filtri attivi (senza ordinamento né paginazione):
     * usata sia dalla tabella sia dall'esportazione.
     */
    private function buildQuery()
    {
        $query = CostCenter::query();
        
        if ($this->search) {
            $query->search($this->search);
        }
        
        if ($this->typeFilter) {
            $query->where('table_references', $this->typeFilter);
        }
        
        if ($this->referenceFilter) {
            $parts = explode('_', $this->referenceFilter, 2);
            if (count($parts) == 2) {
                $query->where('table_references', $parts[0])
                    ->where('id_references', $parts[1]);
            }
        }
        
        if ($this->statusFilter !== '') {
            $query->where('valid', $this->statusFilter);
        }
        
        return $query;
    }

    // ==================== ESPORTAZIONE ====================

    private function exportRows(): array
    {
        $orderByMap = [
            'id' => 'id', 'nome' => 'Nome', 'contrada' => 'Contrada', 'localita' => 'Localita',
            'coltura' => 'Coltura', 'superficie' => 'Superficie', 'costo_h' => 'CostoH',
            'num_h' => 'NumH', 'competenza' => 'Competenza', 'valid' => 'valid',
        ];

        $centers = $this->buildQuery()
            ->with(['ownership', 'entity'])
            ->orderBy($orderByMap[$this->sortField] ?? 'id', $this->sortDirection)
            ->get();

        return $centers->map(function ($c) {
            $isOwn = $c->table_references === 'ownership';
            $rif = $isOwn
                ? ($c->ownership->RagAbbrev ?? $c->ownership->Rag_Soc_intest ?? '')
                : ($c->entity->ragione_sociale ?? trim(($c->entity->nome ?? '') . ' ' . ($c->entity->cognome ?? '')));

            return [
                'id' => $c->id,
                'tipo' => $isOwn ? 'Proprietà' : 'Cliente/Fornitore',
                'riferimento' => (string) $rif,
                'nome' => (string) ($c->Nome ?? ''),
                'contrada' => (string) ($c->Contrada ?? ''),
                'localita' => (string) ($c->Localita ?? ''),
                'foglio' => (string) ($c->Foglio ?? ''),
                'particella' => (string) ($c->Particella ?? ''),
                'coltura' => (string) ($c->Coltura ?? ''),
                'superficie' => (float) ($c->Superficie ?? 0),
                'costo_h' => (float) ($c->CostoH ?? 0),
                'competenza' => (string) ($c->Competenza ?? ''),
                'stato' => $c->valid ? 'Attivo' : 'Disattivo',
            ];
        })->all();
    }

    public function exportExcel()
    {
        if (!Auth::guard('admin')->user()->hasPermission('view_cost_centers')) {
            abort(403, 'Non hai i permessi necessari.');
        }

        $rows = $this->exportRows();

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Centri di costo');

        $headers = ['ID', 'Tipo', 'Riferimento', 'Nome', 'Contrada', 'Località', 'Foglio', 'Particella', 'Coltura', 'Superficie (ha)', 'Costo/h', 'Competenza', 'Stato'];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue([$i + 1, 1], $h);
        }
        $sheet->getStyle('A1:M1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '65A30D']],
        ]);

        $r = 2;
        foreach ($rows as $row) {
            $vals = [$row['id'], $row['tipo'], $row['riferimento'], $row['nome'], $row['contrada'], $row['localita'],
                     $row['foglio'], $row['particella'], $row['coltura'], $row['superficie'], $row['costo_h'], $row['competenza'], $row['stato']];
            foreach ($vals as $i => $v) {
                $sheet->setCellValue([$i + 1, $r], $v);
            }
            $r++;
        }

        $last = max($r - 1, 2);
        $sheet->getStyle("J2:J{$last}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("K2:K{$last}")->getNumberFormat()->setFormatCode('#,##0.00');

        foreach (['A' => 8, 'B' => 18, 'C' => 30, 'D' => 35, 'E' => 20, 'F' => 20, 'G' => 9, 'H' => 11, 'I' => 18, 'J' => 15, 'K' => 10, 'L' => 20, 'M' => 10] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:M{$last}");

        $filename = 'centri_di_costo_' . Carbon::now()->format('Y-m-d') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportPdf()
    {
        if (!Auth::guard('admin')->user()->hasPermission('view_cost_centers')) {
            abort(403, 'Non hai i permessi necessari.');
        }

        $rows = $this->exportRows();
        $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $num = fn($v) => number_format($v, 2, ',', '.');

        $html = '<html><head><meta charset="utf-8"><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:7.5px;color:#111}
            h1{font-size:14px;margin:0 0 2px}
            .sub{color:#555;margin-bottom:8px}
            table{width:100%;border-collapse:collapse}
            th{background:#65a30d;color:#fff;text-align:left;padding:4px;font-size:7.5px}
            td{padding:3px 4px;border-bottom:1px solid #ddd;vertical-align:top}
            .r{text-align:right;white-space:nowrap}
        </style></head><body>';
        $html .= '<h1>Elenco Centri di Costo</h1>';
        $html .= '<div class="sub">Generato il ' . Carbon::now()->format('d/m/Y H:i') . ' &middot; ' . count($rows) . ' centri di costo</div>';
        $html .= '<table><thead><tr><th>ID</th><th>Tipo</th><th>Riferimento</th><th>Nome</th><th>Contrada</th><th>Località</th><th>Fg.</th><th>Part.</th><th>Coltura</th><th class="r">Sup. (ha)</th><th class="r">Costo/h</th><th>Competenza</th><th>Stato</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr><td>' . $esc($row['id']) . '</td><td>' . $esc($row['tipo']) . '</td><td>' . $esc($row['riferimento'])
                . '</td><td>' . $esc($row['nome']) . '</td><td>' . $esc($row['contrada']) . '</td><td>' . $esc($row['localita'])
                . '</td><td>' . $esc($row['foglio']) . '</td><td>' . $esc($row['particella']) . '</td><td>' . $esc($row['coltura'])
                . '</td><td class="r">' . $num($row['superficie']) . '</td><td class="r">' . $num($row['costo_h'])
                . '</td><td>' . $esc($row['competenza']) . '</td><td>' . $esc($row['stato']) . '</td></tr>';
        }
        $html .= '</tbody></table></body></html>';

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)
            ->setPaper('A4', 'landscape')
            ->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'dpi' => 72,
            ]);

        $filename = 'centri_di_costo_' . Carbon::now()->format('Y-m-d') . '.pdf';

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $filename, ['Content-Type' => 'application/pdf']);
    }
    
    // ==================== SORTING ====================
    
    public function sortBy($field)
    {
        $fieldMap = [
            'id' => 'id',
            'nome' => 'Nome',
            'contrada' => 'Contrada',
            'localita' => 'Localita',
            'coltura' => 'Coltura',
            'superficie' => 'Superficie',
            'costo_h' => 'CostoH',
            'num_h' => 'NumH',
            'competenza' => 'Competenza',
            'valid' => 'valid'
        ];
        
        $dbField = $fieldMap[$field] ?? $field;
        
        $validSortFields = ['id', 'Nome', 'Contrada', 'Localita', 'Coltura', 'Superficie', 'CostoH', 'NumH', 'Competenza', 'valid'];
        
        if (!in_array($dbField, $validSortFields)) {
            return;
        }
        
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
        $this->resetPage();
    }
    
    // ==================== FILTRI ====================
    
    public function resetFilters()
    {
        $this->search = '';
        $this->referenceFilter = '';
        $this->statusFilter = '';
        $this->typeFilter = '';
        $this->sortField = 'id';
        $this->sortDirection = 'asc';
        $this->resetPage();
    }
    
    public function updatingSearch()
    {
        $this->resetPage();
    }
    
    public function updatingReferenceFilter()
    {
        $this->resetPage();
    }
    
    public function updatingStatusFilter()
    {
        $this->resetPage();
    }
    
    public function updatingTypeFilter()
    {
        $this->resetPage();
    }
    
    // ==================== VISUALIZZAZIONE SEMPLICE ====================
    
    public function viewCostCenter($id)
    {
        try {
            $costCenter = CostCenter::with(['ownership', 'entity', 'createdBy', 'updatedBy'])->find($id);
            
            if (!$costCenter) {
                $this->dispatch('showError', message: 'Centro di Costo non trovato');
                return;
            }
            
            $this->viewingCostCenter = $costCenter;
            $this->showViewModal = true;
            
        } catch (\Exception $e) {
            $this->dispatch('showError', message: 'Errore nel caricamento: ' . $e->getMessage());
        }
    }
    
    public function closeViewModal()
    {
        $this->showViewModal = false;
        $this->viewingCostCenter = null;
    }

    // ==================== MODAL DETTAGLIO CON FATTURE + ATTIVITÀ ====================

    public function openDetailModal(int $id): void
    {
        try {
            $costCenter = CostCenter::with(['ownership', 'entity'])->find($id);

            if (!$costCenter) {
                $this->dispatch('showError', message: 'Centro di Costo non trovato');
                return;
            }

            $this->detailCostCenter = $costCenter;

            // Default: mese corrente
            $this->detailDateFrom = Carbon::now()->startOfMonth()->format('Y-m-d');
            $this->detailDateTo   = Carbon::now()->endOfMonth()->format('Y-m-d');

            $this->showDetailModal = true;

        } catch (\Exception $e) {
            $this->dispatch('showError', message: 'Errore: ' . $e->getMessage());
        }
    }

    public function closeDetailModal(): void
    {
        $this->showDetailModal = false;
        $this->detailCostCenter = null;
        $this->dispatch('resetDates');
    }

    public function updateDetailDateRange(array $data): void
    {
        $this->detailDateFrom = $data['date_from'];
        $this->detailDateTo   = $data['date_to'];
    }

    /**
     * Fatture (righe fattura) associate al centro di costo nel periodo selezionato.
     * Raggruppa per documento per mostrare una riga per fattura.
     */
    public function getDetailInvoicesProperty()
    {
        if (!$this->detailCostCenter) {
            return collect();
        }

        $query = InvoiceRow::with(['invoiceReceived.entity', 'invoiceReceived.ownership', 'service'])
            ->where('id_cost_center', $this->detailCostCenter->id)
            ->whereNull('invoice_row.deleted_at');

        // Filtro data sulla fattura collegata
        if ($this->detailDateFrom || $this->detailDateTo) {
            $query->where(function ($q) {
                // Fatture ricevute
                $q->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('invoices_received')
                        ->whereColumn('invoices_received.id', 'invoice_row.document_id')
                        ->where('invoice_row.document_type', 'invoice_received')
                        ->when($this->detailDateFrom, fn($s) => $s->whereDate('invoices_received.invoice_date', '>=', $this->detailDateFrom))
                        ->when($this->detailDateTo,   fn($s) => $s->whereDate('invoices_received.invoice_date', '<=', $this->detailDateTo));
                })
                // Fatture emesse
                ->orWhereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('invoices_sent')
                        ->whereColumn('invoices_sent.id', 'invoice_row.document_id')
                        ->where('invoice_row.document_type', 'invoice_sent')
                        ->when($this->detailDateFrom, fn($s) => $s->whereDate('invoices_sent.invoice_date', '>=', $this->detailDateFrom))
                        ->when($this->detailDateTo,   fn($s) => $s->whereDate('invoices_sent.invoice_date', '<=', $this->detailDateTo));
                });
            });
        }

        return $query->orderBy('invoice_row.id', 'desc')->get();
    }

    /**
     * Attività giornaliere con personale per il centro di costo nel periodo.
     * Raggruppa per data → lista staff con ore.
     */
    public function getDetailActivitiesProperty()
    {
        if (!$this->detailCostCenter) {
            return collect();
        }

        $query = Activity::with([
                'service:id,Titolo',
                'staffDetails.staff:id_personale,NomePers,CognomePers,Soprannome',
            ])
            ->where('id_cost_centers', $this->detailCostCenter->id)
            ->when($this->detailDateFrom, fn($q) => $q->whereDate('data_activities', '>=', $this->detailDateFrom))
            ->when($this->detailDateTo,   fn($q) => $q->whereDate('data_activities', '<=', $this->detailDateTo))
            ->orderBy('data_activities', 'asc');

        return $query->get();
    }

    /**
     * Totali riepilogativi per il modal dettaglio.
     */
    public function getDetailTotalsProperty(): array
    {
        if (!$this->detailCostCenter) {
            return ['invoice_total' => 0, 'total_ha' => 0, 'total_ore' => 0];
        }

        $invoiceTotal = $this->detailInvoices->sum('total');

        $activities = $this->detailActivities;
        $totalHa  = $activities->sum('ha');
        $totalOre = $activities->sum(function ($act) {
            return $act->staffDetails->sum('n_ore');
        });

        return [
            'invoice_total' => $invoiceTotal,
            'total_ha'      => $totalHa,
            'total_ore'     => $totalOre,
        ];
    }
    
    // ==================== CAMBIO STATO ====================
    
    public function toggleStatus($id)
    {
        try {
            $costCenter = CostCenter::find($id);
            
            if (!$costCenter) {
                $this->dispatch('showError', message: 'Centro di Costo non trovato');
                return;
            }
            
            $newStatus = $costCenter->valid == 1 ? 0 : 1;
            $costCenter->update([
                'valid' => $newStatus,
                'updated_by' => Auth::guard('admin')->id()
            ]);
            
            $statusText = $newStatus == 1 ? 'attivato' : 'disattivato';
            $this->dispatch('showSuccess', message: "Centro di Costo '{$costCenter->nome}' {$statusText} con successo!");
            $this->resetPage();
            
        } catch (\Exception $e) {
            $this->dispatch('showError', message: 'Errore durante il cambio di stato: ' . $e->getMessage());
        }
    }
    
    // ==================== ELIMINAZIONE ====================
    
    public function confirmDelete($id)
    {
        $costCenter = CostCenter::find($id);
        
        if (!$costCenter) {
            $this->dispatch('showError', message: 'Centro di Costo non trovato');
            return;
        }
        
        if (!Auth::guard('admin')->user()->hasPermission('delete_cost_centers')) {
            $this->dispatch('showError', message: 'Non hai i permessi per eliminare');
            return;
        }
        
        $this->dispatch('confirmDelete', id: $id, name: $costCenter->nome);
    }
    
    public function deleteCostCenter($id)
    {
        try {
            $costCenter = CostCenter::find($id);
            
            if (!$costCenter) {
                $this->dispatch('showError', message: 'Centro di Costo non trovato');
                return;
            }
            
            $name = $costCenter->nome;
            $costCenter->delete();
            
            $this->dispatch('showSuccess', message: "Centro di Costo '{$name}' eliminato con successo!");
            $this->resetPage();
            
        } catch (\Exception $e) {
            $this->dispatch('showError', message: 'Errore durante l\'eliminazione: ' . $e->getMessage());
        }
    }
    
    // ==================== RENDER ====================
    
    public function render()
    {
        return view('livewire.admin.cost-centers-table', [
            'costCenters'   => $this->costCenters,
            'referenceTypes' => $this->referenceTypes,
            'statuses'       => $this->statuses,
            'referenceList'  => $this->referenceList,
        ]);
    }
}