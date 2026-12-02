<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

class BroadcastAuthorizationController extends Controller
{
    public function __invoke(Request $request)
    {
        $request->validate([
            'socket_id' => ['required', 'string', 'max:100', 'regex:/\A[0-9]+\.[0-9]+\z/'],
            'channel_name' => ['required', 'string', 'max:200', 'regex:/\Aprivate-(?:(?:rider|logistics|shipping)-orders|(?:App\.Models\.User|shop-conversation|shop|farm|agrivet-orders)\.[1-9][0-9]*)\z/'],
        ]);

        return Broadcast::auth($request);
    }
}
