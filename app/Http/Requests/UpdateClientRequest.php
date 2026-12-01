<?php

namespace App\Http\Requests;

class UpdateClientRequest extends StoreClientRequest
{
    protected function ignoreId(): int|string|null
    {
        $client = $this->route('client');

        return is_object($client) ? $client->id : $client;
    }
}
