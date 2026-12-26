<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A social media post the post writer drafted. A person copies it to their own pages. */
class MarketingPost extends Model
{
    protected $fillable = ['body', 'status'];
}
