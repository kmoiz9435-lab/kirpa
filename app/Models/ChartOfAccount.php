<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChartOfAccount extends Model
{
    protected $fillable = ['code', 'name', 'account_type', 'status'];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'chart_account_id');
    }
}
