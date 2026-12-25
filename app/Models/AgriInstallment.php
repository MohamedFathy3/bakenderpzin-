<?php

namespace App\Models;

class AgriInstallment extends BaseModel
{
    protected $guarded = ['id'];

    protected $casts = [
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
    ];

    public function contract()
    {
        return $this->belongsTo(AgriContract::class, 'agri_contract_id');
    }
}
