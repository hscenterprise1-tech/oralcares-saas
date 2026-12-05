<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A ready answer to paste into a ticket, or a help article for the team. */
class CompanySupportReply extends Model
{
    public const KINDS = ['reply', 'article'];

    protected $fillable = ['kind', 'title', 'category', 'body', 'updated_by'];
}
