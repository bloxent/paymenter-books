<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Models;

use App\Models\Model;

/** What went to the bookkeeping program: 'asked' (nobody knows yet whether it arrived), 'there', or 'refused'. */
class Sent extends Model
{
    protected $table = 'ext_bxbooks_sent';

    protected $guarded = [];

    protected $casts = ['paper' => 'boolean', 'next_at' => 'datetime', 'tries' => 'integer'];
}
