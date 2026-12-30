<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\InvoicePayment;
use App\Models\InvoiceSent;
use App\Models\Ownership;
use App\Models\Entity;
use App\Models\InstallmentTransaction;
use App\Models\AccountingEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InvoicePaymentsSentTable extends Component
{
    use WithPagination;
    
    protected $paginationTheme = 'tailwind';
    
    // Filtri
    public $search = '';
    public $statusFilter = '';
    public $dateFrom = '';
    public $dateTo = '';
    public $clientFilter = '';
    public $invoiceNumberFilter = '';
    public $perPage = 100;
    
    // Autocomplete Proprietà
    public $ownershipSearch = '';
    public $selectedOwnershipId = null;
    public $selectedOwnershipName = '';
    public $showOwnershipDropdown = false;
    public $ownershipResults;
    
    // Autocomplete Cliente
    public $clientSearch = '';
    public $selectedClientId = null;
    public $selectedClientName = '';
    public $showClientDropdown = false;
    public $clientResults;
    
    // Ordinamento
    public $sortField = 'due_date';
    public $sortDirection = 'asc';
    
    // Modal dettagli
    public $showModal = false;
    public $selectedPayment = null;

    // Chiusura fattura con nota di credito
    public ?int $closingInvoiceId = null;
    public string $closeInvoiceSearch = '';
    public Collection $creditNoteResults;

    // Tipi documento SDI trattati come nota di credito. FIX: prima veniva
    // controllato solo 'TD04', quindi le note di credito salvate con tipo
    // 'TD08' (o comunque diverso da TD04) non comparivano mai nella
    // ricerca "Chiudi fattura con nota di credito", indipendentemente da
    // quanti caratteri si digitavano. Stessa convenzione già usata in
    // InvoiceSentTable / InvoiceSentStatistics / StatisticsGeneral.
    protected const CREDIT_NOTE_TYPES = ['TD04', 'TD08'];
    
    // Eventi ascoltati
    protected $listeners = [
        'refreshPayments' => 'refreshTable',
        'paymentRegistered' => 'refreshTable',
    ];
    
    // Stati disponibili
    public $statuses = [
        'issued' => ['label' => 'In attesa', 'badge_class' => 'bg-yellow-100 text-yellow-800'],
        'partially_paid' => ['label' => 'Pagato parzialmente', 'badge_class' => 'bg-blue-100 text-blue-800'],
        'paid' => ['label' => 'Pagato', 'badge_class' => 'bg-green-100 text-green-800'],
        'overdue' => ['label' => 'Scaduto', 'badge_class' => 'bg-red-100 text-red-800'],
        'closed_credit_note' => ['label' => 'Saldato con NC', 'badge_class' => 'bg-purple-100 text-purple-800'],
    ];
    
    public function mount()
    {
        $this->ownershipResults = new Collection();
        $this->clientResults = new Collection();
        $this->creditNoteResults = new Collection();
        $this->selectedOwnershipId = null;
        $this->selectedOwnershipName = '';
        $this->selectedClientId = null;
        $this->selectedClientName = '';
    }
    
    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
        $this->resetPage();
    }
    
    public function resetFilters()
    {
        $this->search = '';
        $this->statusFilter = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->clientFilter = '';
        $this->invoiceNumberFilter = '';
        $this->selectedOwnershipId = null;
        $this->selectedOwnershipName = '';
        $this->ownershipSearch = '';
        $this->selectedClientId = null;
        $this->selectedClientName = '';
        $this->clientSearch = '';
        $this->ownershipResults = new Collection();
        $this->clientResults = new Collection();
        $this->resetPage();
        
        $this->dispatch('resetDates');
    }
    
    public function clearOwnership()
    {
        $this->selectedOwnershipId = null;
        $this->selectedOwnershipName = '';
        $this->ownershipSearch = '';
        $this->ownershipResults = new Collection();
        $this->resetPage();
        $this->dispatch('clearOwnershipInput');
    }
    
    public function clearClient()
    {
        $this->selectedClientId = null;
        $this->selectedClientName = '';
        $this->clientSearch = '';
        $this->clientResults = new Collection();
        $this->resetPage();
        $this->dispatch('clearClientInput');
    }
    
    public function clearStatus()
    {
        $this->statusFilter = '';
        $this->resetPage();
    }
    
    public function refreshTable()
    {
        $this->resetPage();
    }
    
    public function updatedOwnershipSearch()
    {
        if ($this->selectedOwnershipId && $this->ownershipSearch === $this->selectedOwnershipName) {
            $this->showOwnershipDropdown = false;
            return;
        }
        
        if ($this->selectedOwnershipId) {
            $this->selectedOwnershipId = null;
            $this->selectedOwnershipName = '';
            $this->resetPage();
        }
        
        if (strlen($this->ownershipSearch) < 2) {
            $this->ownershipResults = new Collection();
            $this->showOwnershipDropdown = false;
            return;
        }
        
        $this->ownershipResults = Ownership::where('valid', 1)
            ->where(function($query) {
                $query->where('RagAbbrev', 'like', '%' . $this->ownershipSearch . '%')
                      ->orWhere('Rag_Soc_intest', 'like', '%' . $this->ownershipSearch . '%')
                      ->orWhere('RagSocialePr', 'like', '%' . $this->ownershipSearch . '%');
            })
            ->limit(10)
            ->get()
            ->map(function($item) {
                return (object)[
                    'id' => $item->id_proprieta,
                    'name' => $item->RagAbbrev ?? $item->Rag_Soc_intest ?? 'Proprietà',
                    'ragione_sociale' => $item->Rag_Soc_intest
                ];
            });
        
        $this->showOwnershipDropdown = $this->ownershipResults->isNotEmpty();
    }
    
    public function selectOwnership($id, $name)
    {
        $this->selectedOwnershipId = $id;
        $this->selectedOwnershipName = $name;
        $this->ownershipSearch = $name;
        $this->ownershipResults = new Collection();
        $this->showOwnershipDropdown = false;
        $this->resetPage();
    }
    
    public function updatedClientSearch()
    {
        if ($this->selectedClientId && $this->clientSearch === $this->selectedClientName) {
            $this->showClientDropdown = false;
            return;
        }
        
        if ($this->selectedClientId) {
            $this->selectedClientId = null;
            $this->selectedClientName = '';
            $this->resetPage();
        }
        
        if (strlen($this->clientSearch) < 2) {
            $this->clientResults = new Collection();
            $this->showClientDropdown = false;
            return;
        }
        
        $this->clientResults = Entity::where('valid', 1)
            ->where(function($query) {
                $query->where('ragione_sociale', 'like', '%' . $this->clientSearch . '%')
                      ->orWhere('nome', 'like', '%' . $this->clientSearch . '%')
                      ->orWhere('cognome', 'like', '%' . $this->clientSearch . '%');
            })
            ->limit(10)
            ->get()
            ->map(function($item) {
                return (object)[
                    'id' => $item->id_cliente,
                    'name' => $item->ragione_sociale ?: ($item->nome . ' ' . $item->cognome),
                    'piva' => $item->p_iva
                ];
            });
        
        $this->showClientDropdown = $this->clientResults->isNotEmpty();
    }
    
    public function selectClient($id, $name)
    {
        $this->selectedClientId = $id;
        $this->selectedClientName = $name;
        $this->clientSearch = $name;
        $this->clientResults = new Collection();
        $this->showClientDropdown = false;
        $this->resetPage();
    }
    
    public function showDetails($paymentId)
    {
        $this->selectedPayment = InvoicePayment::with(['payable.entity', 'payable.ownership'])
            ->where('payable_type', InvoiceSent::class)
            ->find($paymentId);
        
        if ($this->selectedPayment) {
            $this->showModal = true;
        }
    }
    
    public function closeModal()
    {
        $this->showModal = false;
        $this->selectedPayment = null;
    }

    // ==================== CHIUSURA FATTURA CON NOTA DI CREDITO ====================

    public function openCloseModal(int $invoiceId): void
    {
        $this->closingInvoiceId = $invoiceId;
        $this->closeInvoiceSearch = '';
        $this->loadCreditNoteCandidates();
    }

    public function closeCloseModal(): void
    {
        $this->closingInvoiceId = null;
        $this->closeInvoiceSearch = '';
        $this->creditNoteResults = new Collection();
    }

    /**
     * Note di credito disponibili per la fattura che si sta chiudendo.
     *
     * FIX "NC a una cifra": prima la ricerca (es. "9") cercava in TUTTE le note
     * di credito di tutti i clienti con LIKE '%9%' e ne prendeva solo 10 senza
     * un ordine preciso, quindi la NC giusta (es. 9/2026) poteva restare fuori.
     * Ora si guardano solo le NC dello STESSO cliente e della STESSA proprietà
     * della fattura, ancora non collegate; l'elenco compare subito all'apertura
     * del modal e la digitazione serve solo a restringerlo.
     */
    private function loadCreditNoteCandidates(): void
    {
        $this->creditNoteResults = new Collection();

        if (!$this->closingInvoiceId) {
            return;
        }

        try {
            $invoice = InvoiceSent::find($this->closingInvoiceId);
            if (!$invoice) {
                return;
            }

            $search = trim($this->closeInvoiceSearch);

            $this->creditNoteResults = InvoiceSent::whereIn('type_invoice', self::CREDIT_NOTE_TYPES)
                ->where('id_entities', $invoice->id_entities)
                ->where('id_ownership', $invoice->id_ownership)
                ->whereNull('closes_invoice_id')
                ->when($search !== '', fn($q) => $q->where(function ($sq) use ($search) {
                    $sq->where('n_invoice', 'like', '%' . $search . '%')
                       ->orWhere('n_invoice_ext', 'like', '%' . $search . '%');
                }))
                ->orderByDesc('data_invoice')
                ->limit(30)
                ->get();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Errore ricerca nota di credito vendite: ' . $e->getMessage());
            $this->creditNoteResults = new Collection();
            $this->dispatch('showError', message: 'Errore nella ricerca: ' . $e->getMessage());
        }
    }

    public function updatedCloseInvoiceSearch(): void
    {
        $this->loadCreditNoteCandidates();
    }

    /**
     * Applica una nota di credito a una fattura, anche per un IMPORTO PARZIALE.
     * Si abbina il minore tra il residuo della fattura e quanto resta della NC:
     * - la fattura si chiude solo se il residuo va a zero, altrimenti resta
     *   "parzialmente pagata" col residuo corretto (es. 2.420 - 820 = 1.600);
     * - la NC si chiude solo se è stata usata per intero.
     */
    public function closeInvoiceWithCreditNote(int $creditNoteId): void
    {
        if (!$this->closingInvoiceId) {
            return;
        }

        DB::beginTransaction();
        try {
            $invoice = InvoiceSent::findOrFail($this->closingInvoiceId);
            $creditNote = InvoiceSent::findOrFail($creditNoteId);

            if ((int) $creditNote->id_entities !== (int) $invoice->id_entities
                || (int) $creditNote->id_ownership !== (int) $invoice->id_ownership) {
                throw new \Exception('La nota di credito deve essere dello stesso cliente e della stessa proprietà della fattura.');
            }

            $invoicePayments = $invoice->payments()->orderBy('due_date')->get();
            $ncPayments = $creditNote->payments()->orderBy('due_date')->get();

            $invoiceResidual = $invoicePayments->sum(fn($p) => max(0, (float) $p->amount - (float) $p->paid_amount));
            $ncRemaining = $ncPayments->sum(fn($p) => max(0, abs((float) $p->amount) - abs((float) $p->paid_amount)));
            if ($ncPayments->isEmpty()) {
                $ncRemaining = abs((float) $creditNote->importo_totale);
            }

            $toAllocate = round(min($invoiceResidual, $ncRemaining), 2);
            if ($toAllocate <= 0.01) {
                throw new \Exception('Niente da abbinare: la fattura non ha residuo o la nota di credito è già stata usata.');
            }

            // Scala dalla fattura, scadenza per scadenza
            $left = $toAllocate;
            foreach ($invoicePayments as $payment) {
                $res = max(0, (float) $payment->amount - (float) $payment->paid_amount);
                if ($res <= 0.01 || $left <= 0.001) {
                    continue;
                }
                $take = min($res, $left);
                $left -= $take;

                $payment->skipAutoStatus = true;
                $payment->paid_amount = round((float) $payment->paid_amount + $take, 2);
                $settled = abs((float) $payment->amount - (float) $payment->paid_amount) <= 0.01;
                $payment->status = $settled ? 'closed_credit_note' : 'partially_paid';
                if ($settled) {
                    $payment->paid_at = now();
                }
                $payment->save();
            }

            // Scala dalla nota di credito
            $ncFullyUsed = ($ncRemaining - $toAllocate) <= 0.01;
            $left = $toAllocate;
            foreach ($ncPayments as $payment) {
                $sign = (float) $payment->amount < 0 ? -1 : 1;
                $res = max(0, abs((float) $payment->amount) - abs((float) $payment->paid_amount));
                if ($res <= 0.01 || $left <= 0.001) {
                    continue;
                }
                $take = min($res, $left);
                $left -= $take;

                $payment->skipAutoStatus = true;
                $payment->paid_amount = round((float) $payment->paid_amount + $sign * $take, 2);
                $settled = abs(abs((float) $payment->amount) - abs((float) $payment->paid_amount)) <= 0.01;
                $payment->status = $settled ? 'closed_credit_note' : 'partially_paid';
                if ($settled) {
                    $payment->paid_at = now();
                }
                $payment->save();
            }

            if ($ncFullyUsed) {
                $creditNote->update(['closes_invoice_id' => $invoice->id]);
            }

            DB::commit();

            $this->closeCloseModal();
            $this->dispatch('showSuccess', message: "Nota di credito {$creditNote->n_invoice} abbinata alla fattura {$invoice->n_invoice} per € " . number_format($toAllocate, 2, ',', '.'));
            $this->dispatch('refreshPayments');
        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('Errore chiusura fattura vendita con NC: ' . $e->getMessage());
            $this->dispatch('showError', message: 'Errore: ' . $e->getMessage());
        }
    }

    public function getPaymentsProperty()
    {
        $query = InvoicePayment::where('payable_type', InvoiceSent::class)
            ->with(['payable.entity', 'payable.ownership'])
            ->join('invoices_sent', 'invoice_payments.payable_id', '=', 'invoices_sent.id')
            ->join('entities', 'invoices_sent.id_entities', '=', 'entities.id_cliente')
            ->select('invoice_payments.*')
            // Mostra SOLO i pagamenti che hanno un residuo > 0
            ->where(function($q) {
                $q->where('invoice_payments.residual_amount', '>', 0.01)
                  ->orWhereRaw('invoice_payments.amount - invoice_payments.paid_amount > 0.01');
            });
        
        // Filtro Proprietà
        if ($this->selectedOwnershipId) {
            $query->where('invoices_sent.id_ownership', $this->selectedOwnershipId);
        }
        
        // Filtro Cliente
        if ($this->selectedClientId) {
            $query->where('invoices_sent.id_entities', $this->selectedClientId);
        }
        
        // Filtro ricerca generica
        if (!empty($this->search)) {
            $query->where(function($q) {
                $q->where('invoices_sent.n_invoice', 'like', '%' . $this->search . '%')
                  ->orWhere('entities.ragione_sociale', 'like', '%' . $this->search . '%')
                  ->orWhere('entities.nome', 'like', '%' . $this->search . '%')
                  ->orWhere('entities.cognome', 'like', '%' . $this->search . '%');
            });
        }
        
        // Filtro stato - escludi 'paid' perché non dovrebbe più apparire
        if (!empty($this->statusFilter)) {
            if ($this->statusFilter !== 'paid') {
                $query->where('invoice_payments.status', $this->statusFilter);
            }
        }
        
        // Filtro data da
        if (!empty($this->dateFrom)) {
            $query->whereDate('invoice_payments.due_date', '>=', $this->dateFrom);
        }
        
        // Filtro data a
        if (!empty($this->dateTo)) {
            $query->whereDate('invoice_payments.due_date', '<=', $this->dateTo);
        }
        
        // Filtro numero fattura
        if (!empty($this->invoiceNumberFilter)) {
            $query->where('invoices_sent.n_invoice', 'like', '%' . $this->invoiceNumberFilter . '%');
        }
        
        // Ordinamento
        if ($this->sortField === 'client_name') {
            $query->orderBy('entities.ragione_sociale', $this->sortDirection);
        } elseif ($this->sortField === 'invoice_number') {
            $query->orderBy('invoices_sent.n_invoice', $this->sortDirection);
        } elseif ($this->sortField === 'amount') {
            $query->orderBy('invoice_payments.amount', $this->sortDirection);
        } elseif ($this->sortField === 'residual_amount') {
            $query->orderBy('invoice_payments.residual_amount', $this->sortDirection);
        } else {
            $query->orderBy($this->sortField, $this->sortDirection);
        }
        
        if ($this->perPage == 100000) {
            return $query->paginate($query->count());
        }
        
        return $query->paginate($this->perPage);
    }

    /**
     * Genera l'URL per l'esportazione PDF con tutti i filtri attivi.
     */
    public function getExportPdfUrl()
    {
        return route('admin.invoice-payments-sent.export-pdf', $this->exportParams());
    }

    /**
     * Genera l'URL per l'esportazione Excel con tutti i filtri attivi.
     */
    public function getExportExcelUrl()
    {
        return route('admin.invoice-payments-sent.export-excel', $this->exportParams());
    }

    /**
     * Costruisce l'array di query string con i filtri attualmente attivi
     * nella tabella, da passare alle route di export.
     */
    protected function exportParams(): array
    {
        $params = [];

        if ($this->selectedOwnershipId) {
            $params['ownership_id'] = $this->selectedOwnershipId;
        }
        if ($this->selectedClientId) {
            $params['client_id'] = $this->selectedClientId;
        }
        if ($this->statusFilter) {
            $params['status'] = $this->statusFilter;
        }
        if ($this->dateFrom) {
            $params['date_from'] = $this->dateFrom;
        }
        if ($this->dateTo) {
            $params['date_to'] = $this->dateTo;
        }
        if ($this->invoiceNumberFilter) {
            $params['invoice_number'] = $this->invoiceNumberFilter;
        }
        if ($this->search) {
            $params['search'] = $this->search;
        }

        return $params;
    }
    
    public function render()
    {
        return view('livewire.admin.invoice-payments-sent-table', [
            'payments' => $this->payments,
        ]);
    }
}