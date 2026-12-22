<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One email of a prospect's sequence. "unconfirmed" means Zoho was asked to send it
 * but never answered clearly, so a person must check before it is sent again.
 */
class ProspectEmail extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'step' => 'integer',
        'due_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    /** Next in line: a first email to approve, or a follow-up that has fallen due. */
    public function scopeReadyToSend(Builder $query): void
    {
        $query->where('status', 'draft')->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('step', 1)->whereRelation('prospect', 'status', 'ready'))
            ->orWhere(fn ($q) => $q->where('due_at', '<=', now())->whereRelation('prospect', 'status', 'contacted')));
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }
}
