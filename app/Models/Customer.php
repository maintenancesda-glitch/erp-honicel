<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'code', 'name', 'npwp', 'payment_term_days', 'address',
        'shipping_address', 'phone', 'email', 'is_active',
    ];

    protected function casts(): array
    {
        return ['payment_term_days' => 'integer', 'is_active' => 'boolean'];
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    public function customerPurchaseOrders(): HasMany
    {
        return $this->hasMany(CustomerPurchaseOrder::class);
    }
}
