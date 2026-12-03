<?php

namespace App\Http\Requests;

class UpdateSupplierRequest extends StoreSupplierRequest
{
    protected function ignoreId(): int|string|null
    {
        $supplier = $this->route('supplier');

        return is_object($supplier) ? $supplier->id : $supplier;
    }
}
