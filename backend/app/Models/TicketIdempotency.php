<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'idempotency_key', 'request_hash'])]
class TicketIdempotency extends Model
{
    protected $table = 'ticket_idempotency_keys';
}
