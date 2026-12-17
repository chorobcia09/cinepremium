<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Rejestracja nowego klienta (przepływ F40 zdarzenie_rejestracji → 7.0 Analityka).
 * Nasłuchiwacz zapisujący zanonimizowane zdarzenie powstaje w fazie analityki.
 */
class ClientRegistered
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
