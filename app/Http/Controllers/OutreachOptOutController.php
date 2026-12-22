<?php

namespace App\Http\Controllers;

use App\Models\Prospect;
use App\Services\Outreach\OutreachSender;
use Illuminate\Contracts\View\View;

/**
 * The opt-out link in every outreach email. Opening it only shows a button, because
 * mail scanners open links by themselves.
 */
class OutreachOptOutController extends Controller
{
    public function show(Prospect $prospect): View
    {
        return view('outreach.opt-out', ['prospect' => $prospect, 'done' => $prospect->status === 'opted_out']);
    }

    public function store(Prospect $prospect, OutreachSender $sender): View
    {
        $sender->optOut($prospect);

        return view('outreach.opt-out', ['prospect' => $prospect, 'done' => true]);
    }
}
