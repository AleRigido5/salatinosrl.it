<?php
// app/Models/StaffPayrollMonth.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffPayrollMonth extends Model
{
    protected $table = 'staff_payroll_months';

    protected $fillable = [
        'id_staff',
        'id_ownership',
        'anno',
        'mese',
        'giornate_busta_paga',
        'valore_busta_paga',
        'trattenute',
        'contributo',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'anno' => 'integer',
        'mese' => 'integer',
        'giornate_busta_paga' => 'integer',
        'valore_busta_paga' => 'decimal:2',
        'trattenute' => 'decimal:2',
        'contributo' => 'decimal:2',
    ];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'id_staff', 'id_personale');
    }

    public function ownership(): BelongsTo
    {
        return $this->belongsTo(Ownership::class, 'id_ownership', 'id_proprieta');
    }
}
