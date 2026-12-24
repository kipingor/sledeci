<?php

namespace Sledeci\Accounting\Exceptions;

use Illuminate\Http\Request;

/** The ledger refused a change (closed period, missing account or exchange rate); shown to the user as a message. */
class LedgerException extends \RuntimeException
{
    public function render(Request $request)
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->getMessage()], 422)
            : back()->with('error', $this->getMessage());
    }
}
