<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransferMethod extends Model
{
    protected $fillable = ['name', 'holder', 'account', 'instructions', 'active'];

    public function destination(): array
    {
        return $this->only('name', 'holder', 'account');
    }
}
