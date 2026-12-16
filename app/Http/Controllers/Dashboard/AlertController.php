<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use Illuminate\Http\RedirectResponse;

class AlertController extends Controller
{
    /** «تمام»: the person saw it (the alert leaves his list; the cause is not touched) */
    public function read(Alert $alert): RedirectResponse
    {
        $alert->update(['read_at' => now()]);

        return back();
    }
}
