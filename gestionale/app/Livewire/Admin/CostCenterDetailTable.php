<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use App\Models\CostCenter;
use App\Models\InvoiceRow;
use App\Models\Activity;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CostCenterDetailTable extends Component
{
    public $costCenter;
    public $costCenterId;
    public $dateFrom = '';
    public $dateTo = '';
    
    // Tab attiva: sales, activities, purchases, ddt_purchases, ddt_sales, entries
    public $activeTab = 'sales';
    
    // Filtri attività
    public $activitySearch = '';
    public $activityServiceFilter = '';
    public $activityStaffFilter = '';
    
    // Ordinamento fatture
    public $invoiceSortField = 'invoice_date';
    public $invoiceSortDirection = 'desc';
    
    // Ordinamento attività
    public $activitySortField = 'data_activities';
    public $activitySortDirection = 'desc';
    
    protected $listeners = [
        'dateRangeUpdated' => 'updateDateRange',
    ];
    
    public function mount($costCenterId)
    {
        $this->costCenterId = $costCenterId;
        $this->costCenter = CostCenter::with(['ownership', 'entity'])->findOrFail($costCenterId);
        
        // Default: ultimi 3 mesi
        $this->dateFrom = Carbon::now()->subMonths(3)->format('Y-m-d');
        $this->dateTo = Carbon::now()->format('Y-m-d');
    }
    
    public function updateDateRange($data)
    {
        $this->dateFrom = $data['date_from'];
        $this->dateTo = $data['date_to'];
    }
    
    public function setActiveTab($tab)
    {
        if (!in_array($tab, ['sales', 'activities', 'purchases', 'ddt_purchases', 'ddt_sales', 'entries'], true)) {
            return;
        }
        $this->activeTab = $tab;
    }
    
    // ==================== ORDINAMENTO FATTURE ====================
    
    public function sortInvoicesBy($field)
    {
        if ($this->invoiceSortField === $field) {
            $this->invoiceSortDirection = $this->invoiceSortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->invoiceSortField = $field;
            $this->invoiceSortDirection = 'asc';
        }
    }
    
    // ==================== ORDINAMENTO ATTIVITÀ ====================
    
    public function sortActivitiesBy($field)
    {
        if ($this->activitySortField === $field) {
            $this->activitySortDirection = $this->activitySortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->activitySortField = $field;
            $this->activitySortDirection = 'asc';
        }
    }
    
    // ==================== FILTRI ATTIVITÀ ====================
    
    public function updatedActivitySearch()
    {
        // Reset paginazione se usi paginazione
    }
    
    public function updatedActivityServiceFilter()
    {
        // Reset paginazione se usi paginazione
    }
    
    public function updatedActivityStaffFilter()
    {
        // Reset paginazione se usi paginazione
    }
    
    public function clearActivityFilters()
    {
        $this->activitySearch = '';
        $this->activityServiceFilter = '';
        $this->activityStaffFilter = '';
    }
    
    // ==================== PROPRIETÀ ====================
    
    /**
     * Fatture associate al centro di costo nel periodo selezionato
     * Raggruppa per documento
     */
    /**
     * URL degli allegati (PDF) di una fattura di acquisto: il campo e' un JSON con un array di URL.
     */
    private function attachmentUrls($attachment): array
    {
        if (empty($attachment)) {
            return [];
        }

        $urls = is_string($attachment) ? json_decode($attachment, true) : $attachment;

        return is_array($urls)
            ? array_values(array_filter($urls, fn($u) => is_string($u) && preg_match('#^https?://#i', $u)))
            : [];
    }

    /**
     * Vendite (fatture emesse) del centro di costo nel periodo
     */
    public function getSalesInvoicesProperty()
    {
        return $this->buildInvoices('invoice_sent');
    }

    /**
     * Acquisti (fatture ricevute) del centro di costo nel periodo
     */
    public function getPurchaseInvoicesProperty()
    {
        return $this->buildInvoices('invoice_received');
    }

    private function buildInvoices(string $docType)
    {
        $isSent = $docType === 'invoice_sent';
        $docTable = $isSent ? 'invoices_sent' : 'invoices_received';
        $relation = $isSent ? 'invoiceSent' : 'invoiceReceived';

        $query = InvoiceRow::with([$relation . '.entity', $relation . '.ownership'])
            ->where('id_cost_center', $this->costCenterId)
            ->where('document_type', $docType)
            ->whereNull('invoice_row.deleted_at');

        if ($this->dateFrom || $this->dateTo) {
            $query->whereExists(function ($sub) use ($docTable) {
                $sub->select(DB::raw(1))
                    ->from($docTable)
                    ->whereColumn($docTable . '.id', 'invoice_row.document_id')
                    ->when($this->dateFrom, fn($q) => $q->where($docTable . '.data_invoice', '>=', $this->dateFrom))
                    ->when($this->dateTo, fn($q) => $q->where($docTable . '.data_invoice', '<=', $this->dateTo));
            });
        }

        $invoices = [];
        foreach ($query->get() as $row) {
            $invoice = $row->{$relation};
            if (!$invoice) {
                continue;
            }
            $key = $row->document_id;
            if (!isset($invoices[$key])) {
                $invoices[$key] = [
                    'id' => $invoice->id,
                    'type' => $isSent ? 'sent' : 'received',
                    'number' => $invoice->n_invoice,
                    'date' => $invoice->data_invoice,
                    'entity_name' => $invoice->entity->ragione_sociale ?? trim(($invoice->entity->nome ?? '') . ' ' . ($invoice->entity->cognome ?? '')),
                    'ownership' => $invoice->ownership->RagAbbrev ?? $invoice->ownership->Rag_Soc_intest ?? '-',
                    'total' => 0,
                    'attachments' => $isSent ? [] : $this->attachmentUrls($invoice->attachment),
                ];
            }
            $invoices[$key]['total'] += $row->total;
        }

        $desc = $this->invoiceSortDirection === 'desc';
        $field = $this->invoiceSortField === 'invoice_date' ? 'date' : 'total';

        return collect($invoices)->sortBy($field, SORT_REGULAR, $desc)->values();
    }

    /**
     * DDT del centro di costo ('acquisto' | 'vendita') nel periodo
     */
    private function buildDdt(string $type)
    {
        return \App\Models\WarehouseDdt::with(['entity', 'ownership'])
            ->where('type', $type)
            ->where('id_cost_centers', $this->costCenterId)
            ->when($this->dateFrom, fn($q) => $q->where('ddt_date', '>=', $this->dateFrom))
            ->when($this->dateTo, fn($q) => $q->where('ddt_date', '<=', $this->dateTo))
            ->orderBy('ddt_date', 'desc')
            ->get();
    }

    public function getDdtPurchasesProperty()
    {
        return $this->buildDdt('acquisto');
    }

    public function getDdtSalesProperty()
    {
        return $this->buildDdt('vendita');
    }

    /**
     * Movimenti di Prima Nota del centro di costo nel periodo
     */
    public function getEntriesProperty()
    {
        return \App\Models\AccountingEntry::with(['bankAccount', 'paymentMethod'])
            ->where('id_cost_centers', $this->costCenterId)
            ->when($this->dateFrom, fn($q) => $q->where('entry_date', '>=', $this->dateFrom))
            ->when($this->dateTo, fn($q) => $q->where('entry_date', '<=', $this->dateTo))
            ->orderBy('entry_date', 'desc')
            ->get();
    }

    /**
     * Attività giornaliere con personale per il centro di costo nel periodo
     */
    public function getActivitiesProperty()
    {
        $query = Activity::with([
                'service:id,Titolo',
                'staffDetails.staff:id_personale,NomePers,CognomePers,Soprannome',
                'staffDetails.ownership'
            ])
            ->where('id_cost_centers', $this->costCenterId)
            ->when($this->dateFrom, fn($q) => $q->whereDate('data_activities', '>=', $this->dateFrom))
            ->when($this->dateTo, fn($q) => $q->whereDate('data_activities', '<=', $this->dateTo))
            ->when($this->activitySearch, function($q) {
                $search = '%' . $this->activitySearch . '%';
                $q->where(function($sq) use ($search) {
                    $sq->where('note', 'like', $search)
                      ->orWhere('invoice_references', 'like', $search);
                });
            })
            ->when($this->activityServiceFilter, fn($q) => $q->where('id_services', $this->activityServiceFilter))
            ->when($this->activityStaffFilter, function($q) {
                $q->whereHas('staffDetails', fn($sq) => $sq->where('id_staff', $this->activityStaffFilter));
            })
            ->orderBy($this->activitySortField, $this->activitySortDirection);
        
        return $query->get();
    }
    
    /**
     * Lista servizi per filtro
     */
    public function getServicesListProperty()
    {
        return \App\Models\Service::where('Stato', 1)
            ->orderBy('Titolo')
            ->get(['id', 'Titolo']);
    }
    
    /**
     * Lista personale per filtro
     */
    public function getStaffListProperty()
    {
        return \App\Models\Staff::where('valid', 1)
            ->orderBy('CognomePers')
            ->get(['id_personale as id', 'NomePers', 'CognomePers', 'Soprannome']);
    }
    
    /**
     * Totali riepilogativi (solo del tab attivo)
     */
    public function getTotalsProperty()
    {
        $t = [];
        switch ($this->activeTab) {
            case 'sales':
                $t['invoice_total'] = $this->salesInvoices->sum('total');
                break;
            case 'purchases':
                $t['invoice_total'] = $this->purchaseInvoices->sum('total');
                break;
            case 'activities':
                $acts = $this->activities;
                $t['total_ha'] = $acts->sum('ha');
                $t['total_ore'] = $acts->sum(fn($act) => $act->staffDetails->sum('n_ore'));
                $t['total_cost'] = $acts->sum(fn($act) => $act->staffDetails->sum(fn($d) => $d->total_cost));
                break;
            case 'entries':
                $e = $this->entries;
                $t['in'] = $e->where('type', 'entrata')->sum('amount');
                $t['out'] = $e->where('type', 'uscita')->sum('amount');
                break;
        }
        return $t;
    }

    public function getFormattedDateFromAttribute()
    {
        return $this->dateFrom ? Carbon::parse($this->dateFrom)->format('d/m/Y') : '-';
    }
    
    public function getFormattedDateToAttribute()
    {
        return $this->dateTo ? Carbon::parse($this->dateTo)->format('d/m/Y') : '-';
    }
    
    public function render()
    {
        // Carica SOLO i dati del tab attivo (gli altri tab si caricano al clic)
        $data = ['totals' => $this->totals];
        switch ($this->activeTab) {
            case 'sales':      $data['salesInvoices'] = $this->salesInvoices; break;
            case 'purchases':  $data['purchaseInvoices'] = $this->purchaseInvoices; break;
            case 'ddt_purchases': $data['ddtList'] = $this->ddtPurchases; break;
            case 'ddt_sales':  $data['ddtList'] = $this->ddtSales; break;
            case 'entries':    $data['entries'] = $this->entries; break;
            case 'activities':
                $data['activities'] = $this->activities;
                $data['servicesList'] = $this->servicesList;
                $data['staffList'] = $this->staffList;
                break;
        }

        return view('livewire.admin.cost-center-detail-table', $data);
    }
}
