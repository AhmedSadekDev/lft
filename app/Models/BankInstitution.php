<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankInstitution extends Model
{
    protected $guarded = ['id'];

    public function accounts(): HasMany
    {
        return $this->hasMany(Bank::class, 'institution_id');
    }
}
