<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An email in someone's mailbox that has been checked for new business. Only that person may see it. "ignored" rows hold
 * only the message id, so private mail is not copied into Sledeci.
 */
class EmailSuggestion extends Model
{
    public const STATUSES = ['ignored', 'suggested', 'converted', 'dismissed'];

    protected $guarded = ['id'];

    protected $casts = ['message_at' => 'datetime'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
